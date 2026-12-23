// Marcação: progresso por passos e resumo em direto.
// Só lê e mostra o que está nos campos. Não altera valores, nomes, validação nem o envio do formulário.
(function () {
    var form = document.querySelector('[data-booking]');

    if (!form) {
        return;
    }

    var service = form.querySelector('#service_id');
    var barber = form.querySelector('#barber_id');
    var date = form.querySelector('#date');
    var time = form.querySelector('#time');

    if (!service || !barber || !date || !time) {
        return;
    }

    var steps = [].slice.call(form.querySelectorAll('[data-booking-step]'));
    var fields = [].slice.call(form.querySelectorAll('[data-step-field]'));
    var out = {
        service: form.querySelector('[data-sum="service"]'),
        barber: form.querySelector('[data-sum="barber"]'),
        when: form.querySelector('[data-sum="when"]'),
        price: form.querySelector('[data-sum="price"]'),
    };

    var EMPTY = 'Por escolher';
    var dayFormat = new Intl.DateTimeFormat(document.documentElement.lang || 'en', { weekday: 'long', day: 'numeric', month: 'long' });

    function addMinutes(hhmm, minutes) {
        var parts = hhmm.split(':');
        var total = parseInt(parts[0], 10) * 60 + parseInt(parts[1], 10) + minutes;
        var h = Math.floor(total / 60) % 24;
        var m = total % 60;
        return String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0');
    }

    function dayLabel(value) {
        var p = value.split('-');
        var d = new Date(parseInt(p[0], 10), parseInt(p[1], 10) - 1, parseInt(p[2], 10));
        if (isNaN(d)) { return value; }
        var text = dayFormat.format(d);
        return text.charAt(0).toUpperCase() + text.slice(1);
    }

    function update() {
        var option = service.options[service.selectedIndex];
        var barberOption = barber.options[barber.selectedIndex];
        var minutes = option && option.dataset.duration ? parseInt(option.dataset.duration, 10) : 0;

        var done = {
            service: service.value !== '',
            barber: barber.value !== '',
            date: date.value !== '',
            time: time.value !== '',
        };

        out.service.textContent = done.service
            ? option.dataset.name + (minutes ? ' · ' + minutes + ' min' : '')
            : EMPTY;

        out.barber.textContent = done.barber ? barberOption.textContent.trim() : EMPTY;
        out.price.textContent = done.service && option.dataset.price ? option.dataset.price : '—';

        if (done.date && done.time) {
            out.when.textContent = dayLabel(date.value) + ', ' + time.value
                + (minutes ? ' até ' + addMinutes(time.value, minutes) : '');
        } else if (done.date) {
            out.when.textContent = dayLabel(date.value);
        } else {
            out.when.textContent = EMPTY;
        }

        var current = null;

        ['service', 'barber', 'date', 'time'].forEach(function (key) {
            if (current === null && !done[key]) {
                current = key;
            }
        });

        steps.forEach(function (step) {
            var key = step.getAttribute('data-booking-step');
            step.classList.toggle('is-done', done[key]);
            step.classList.toggle('is-current', key === current);

            if (key === current) {
                step.setAttribute('aria-current', 'step');
            } else {
                step.removeAttribute('aria-current');
            }
        });

        fields.forEach(function (field) {
            field.classList.toggle('is-current', field.getAttribute('data-step-field') === current);
        });
    }

    // O script que filtra os barbeiros foi registado antes deste, por isso corre primeiro.
    [service, barber, date, time].forEach(function (el) {
        el.addEventListener('change', update);
        el.addEventListener('input', update);
    });

    update();

    // Feedback ao enviar: o botão mostra que está a trabalhar, sem ser desativado.
    var submit = form.querySelector('button[type="submit"]');

    form.addEventListener('submit', function () {
        if (submit) {
            submit.classList.add('is-sending');
            submit.setAttribute('aria-busy', 'true');
        }
    });

    window.addEventListener('pageshow', function () {
        if (submit) {
            submit.classList.remove('is-sending');
            submit.removeAttribute('aria-busy');
        }
    });
})();
