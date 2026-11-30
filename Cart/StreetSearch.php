<?php

namespace Okay\Modules\Sviat\NovaPoshta\Cart;

use Okay\Modules\Sviat\NovaPoshta\Api\NpApiException;
use Okay\Modules\Sviat\NovaPoshta\Api\NpErrorKind;
use Okay\Modules\Sviat\NovaPoshta\Api\OldApi\OldApiClient;
use Okay\Modules\Sviat\NovaPoshta\Quote\AddressCityResolver;
use Okay\Modules\Sviat\NovaPoshta\Quote\CityRefUnavailable;
use Okay\Modules\Sviat\NovaPoshta\Waybills\AddressNames;

/**
 * Підказки вулиць для адресної доставки. У новому API немає довідника вулиць (06.11.2026);
 * старий `getStreet` за Ref міста дає Ref вулиці, потрібний пізніше для адресного відправлення.
 * Збій означає лише відсутність підказок: покупець усе одно може ввести вулицю.
 */
final class StreetSearch
{
    private const int MIN = 2;
    private const int MAX = 50;
    private const int TIMEOUT_SECONDS = 5;

    public function __construct(
        private readonly OldApiClient $api,
        private readonly AddressCityResolver $cities,
    ) {
    }

    /** @return array{streets: list<array{ref:string, name:string}>, problem: ?string} */
    public function find(object $settlement, string $raw): array
    {
        $query = trim(preg_replace('/[\p{Cc}\p{Cf}]+/u', '', $raw) ?? '');
        $length = mb_strlen($query);
        if ($length < self::MIN || $length > self::MAX) {
            return ['streets' => [], 'problem' => null];
        }
        try {
            $cityRef = $this->cities->forSettlement($settlement);
        } catch (CityRefUnavailable) {
            return ['streets' => [], 'problem' => 'unreachable'];
        }
        if ($cityRef === null) {
            return ['streets' => [], 'problem' => 'no_city_ref'];
        }
        try {
            $rows = $this->streets($cityRef, $query);
            // getStreet шукає весь рядок підряд, а «Миколи Корищенка» в довіднику записана як «Корищенка Миколи».
            $name = AddressNames::streetCore($query);
            if ($rows === [] && count(AddressNames::words($name)) > 1) {
                $typed = preg_split("/[^\\p{L}\\d']+/u", $query, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                usort($typed, static fn(string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));
                $rows = array_values(array_filter(
                    $this->streets($cityRef, $typed[0]),
                    static fn($row): bool => is_array($row) && AddressNames::hasAllWords((string)($row['Description'] ?? ''), $name),
                ));
            }
        } catch (NpApiException $e) {
            return ['streets' => [], 'problem' => $e->kind === NpErrorKind::Rejected ? null : 'unreachable'];
        }

        $streets = [];
        foreach ($rows as $row) {
            $ref = is_array($row) ? (string)($row['Ref'] ?? '') : '';
            if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $ref)) {
                $streets[] = ['ref' => $ref, 'name' => trim((string)($row['StreetsType'] ?? '') . ' ' . (string)($row['Description'] ?? ''))];
            }
        }

        return ['streets' => $streets, 'problem' => null];
    }

    /** @throws NpApiException */
    private function streets(string $cityRef, string $query): array
    {
        return $this->api->quick(self::TIMEOUT_SECONDS)->call('Address', 'getStreet', ['CityRef' => $cityRef, 'FindByString' => $query, 'Limit' => '10', 'Page' => '1']);
    }
}
