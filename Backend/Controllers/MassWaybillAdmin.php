<?php

namespace Okay\Modules\Sviat\NovaPoshta\Backend\Controllers;

use Okay\Admin\Controllers\IndexAdmin;
use Okay\Modules\Sviat\NovaPoshta\Orders\OrdersMassAction;

/**
 * Список замовлень надсилає сюди вибрані замовлення частинами (`controller=Sviat.NovaPoshta.MassWaybillAdmin`):
 * кожна частина вкладається в таймаут проксі, скільки б замовлень не вибрали.
 * Доступ потребує права `orders` і CSRF-токена.
 */
class MassWaybillAdmin extends IndexAdmin
{
    public function fetch(OrdersMassAction $massAction)
    {
        if (!$this->request->method('post')) {
            $this->answer(405, ['ok' => false]);

            return;
        }
        // Сток 4.5.3 checkSession() очищає $_POST за хибного токена, тому POST читається до перевірки.
        $post = $_POST;
        $sessionOk = (bool)$this->request->checkSession();
        $done = $massAction->part($post, $sessionOk, $_SESSION);
        if ($done === null) {
            $this->answer($sessionOk ? 400 : 403, ['ok' => false]);

            return;
        }
        $this->answer(200, ['ok' => true, 'done' => $done]);
    }

    private function answer(int $status, array $body): void
    {
        $this->response->setStatusCode($status);
        $this->response->setContent(json_encode($body, JSON_UNESCAPED_UNICODE), RESPONSE_JSON);
    }
}
