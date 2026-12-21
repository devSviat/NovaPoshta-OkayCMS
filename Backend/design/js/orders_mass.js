/* «Створити накладні Нової Пошти» у списку замовлень. Замість одного POST на всі вибрані замовлення
   сторінка надсилає їх у MassWaybillAdmin частинами: кожна частина вкладається в таймаут проксі,
   а менеджер бачить, скільки вже оброблено. Звіт сервер складає в сесії й показує після перезавантаження. */
(function () {
    'use strict';

    // Кілька секунд на частину: ТТН створюються по черзі, бо паралельні запити впираються в ліміт НП.
    var CHUNK = 5;

    function format(template, values) {
        return template.replace(/%(\d)\$s/g, function (match, index) {
            return String(values[Number(index) - 1]);
        }).replace('%s', String(values[0]));
    }

    function progressBox(form) {
        var box = document.createElement('div');
        box.className = 'boxed np-mass fn_np_mass_progress';
        box.setAttribute('role', 'status');
        var title = document.createElement('div');
        title.className = 'np-mass__title';
        box.appendChild(title);
        form.parentNode.insertBefore(box, form);
        box.scrollIntoView({ block: 'nearest' });
        return title;
    }

    function run(form, option, ids) {
        var url = option.getAttribute('data-np-mass-url');
        var progress = option.getAttribute('data-np-mass-progress') || '';
        var errorText = option.getAttribute('data-np-mass-error') || '';
        var token = form.querySelector('input[name="session_id"]');
        var buttons = form.querySelectorAll('button[type="submit"]');
        var title = progressBox(form);
        var total = ids.length;
        var queue = ids.slice();
        var processed = 0;
        var started = false;

        var leave = function (event) {
            event.preventDefault();
            event.returnValue = '';
        };
        window.addEventListener('beforeunload', leave);
        buttons.forEach(function (button) {
            button.disabled = true;
        });

        var finish = function () {
            window.removeEventListener('beforeunload', leave);
            window.location.reload();
        };
        // Без перезавантаження: відповідь могла зіпсуватися вже після того, як сервер створив накладні й записав
        // звіт у сесію. Звіт покаже наступне відкриття списку, а менеджер бачить, що сталося.
        var fail = function () {
            window.removeEventListener('beforeunload', leave);
            title.textContent = errorText;
            buttons.forEach(function (button) {
                button.disabled = false;
            });
        };

        var step = function () {
            if (!queue.length) {
                finish();
                return;
            }
            title.textContent = format(progress, [processed, total]);
            var body = new URLSearchParams({ session_id: token ? token.value : '', first: started ? '0' : '1', total: String(total) });
            queue.slice(0, CHUNK).forEach(function (id) {
                body.append('ids[]', id);
            });
            fetch(url, { method: 'POST', body: body, credentials: 'same-origin' })
                .then(function (response) {
                    if (!response.ok) {
                        throw new Error('HTTP ' + response.status);
                    }
                    return response.json();
                })
                .then(function (data) {
                    var done = (data && Array.isArray(data.done) ? data.done : []).map(String);
                    // Сервер не взяв жодного замовлення: повтор нічого не змінить.
                    if (!done.length) {
                        if (started) {
                            finish();
                        } else {
                            fail();
                        }
                        return;
                    }
                    started = true;
                    processed += done.length;
                    queue = queue.filter(function (id) {
                        return done.indexOf(id) === -1;
                    });
                    step();
                })
                .catch(fail);
        };
        step();
    }

    // Capture: спрацьовує раніше за обробники ядра на формі списку.
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form.matches || !form.matches('.fn_form_list') || !window.fetch || !window.URLSearchParams) {
            return;
        }
        var select = form.querySelector('select[name="action"]');
        var option = select ? select.options[select.selectedIndex] : null;
        if (!option || !option.hasAttribute('data-np-mass-url')) {
            return;
        }
        var ids = Array.prototype.map.call(form.querySelectorAll('input[name="check[]"]:checked'), function (input) {
            return input.value;
        });
        if (!ids.length) {
            return;
        }
        event.preventDefault();
        event.stopImmediatePropagation();
        run(form, option, ids);
    }, true);
})();
