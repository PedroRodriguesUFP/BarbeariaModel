// Movimento da interface (GSAP + ScrollTrigger).
//
// - Só corre se a pessoa não pediu "movimento reduzido" (o <head> só põe .has-motion nesse caso).
// - Se as bibliotecas não carregarem, tira .has-motion e o conteúdo fica visível como sempre esteve.
// - Não toca nos cartões/listas que já entram por CSS (animation-timeline) nem nos elementos com
//   inclinação 3D (data-tilt), para não haver dois movimentos a competir.
(function () {
    var root = document.documentElement;

    if (!root.classList.contains('has-motion')) {
        return;
    }

    var REVEAL = '.page-head, .kpi, .chart-card, .table-wrap, .section > h2, .section > .sub, .section .more';
    var HERO_TEXT = '.hero h1, .hero .lead, .hero .actions';

    // Nada para animar nesta página: não carrega as bibliotecas.
    if (!document.querySelector(REVEAL + ', ' + HERO_TEXT + ', .hero .stage')) {
        root.classList.remove('has-motion');
        return;
    }

    var base = document.currentScript
        ? new URL('vendor/', document.currentScript.src).href
        : '/js/vendor/';

    function load(file) {
        return new Promise(function (resolve, reject) {
            var script = document.createElement('script');
            script.src = base + file;
            script.onload = resolve;
            script.onerror = reject;
            document.head.appendChild(script);
        });
    }

    function giveUp() {
        root.classList.remove('has-motion');
    }

    var failsafe = setTimeout(giveUp, 4000);

    Promise.all([load('gsap.min.js'), load('ScrollTrigger.min.js')])
        .then(function () {
            clearTimeout(failsafe);
            start();
        })
        .catch(function () {
            clearTimeout(failsafe);
            giveUp();
        });

    function start() {
        gsap.registerPlugin(ScrollTrigger);
        gsap.defaults({ ease: 'power3.out' });

        intro();
        parallax();
        reveals();

        window.addEventListener('load', function () { ScrollTrigger.refresh(); });
    }

    // Um único momento de entrada: título, texto e botões do hero, depois o palco.
    function intro() {
        var text = gsap.utils.toArray(HERO_TEXT);
        var stage = document.querySelector('.hero .stage');

        if (!text.length && !stage) {
            return;
        }

        var timeline = gsap.timeline({ delay: 0.05 });

        if (text.length) {
            timeline.fromTo(
                text,
                { opacity: 0, y: 28 },
                { opacity: 1, y: 0, duration: 0.8, stagger: 0.12, clearProps: 'transform' }
            );
        }

        if (stage) {
            timeline.fromTo(stage, { opacity: 0 }, { opacity: 1, duration: 1 }, text.length ? 0.2 : 0);
        }
    }

    // O texto do hero sobe um pouco mais devagar do que a página. Só em ecrãs largos.
    function parallax() {
        var text = document.querySelector('.hero > div:first-child');

        if (!text) {
            return;
        }

        gsap.matchMedia().add('(min-width: 56rem)', function () {
            gsap.to(text, {
                y: -56,
                ease: 'none',
                scrollTrigger: {
                    trigger: '.hero',
                    start: 'top top',
                    end: 'bottom top',
                    scrub: 0.6,
                },
            });
        });
    }

    // Blocos que ainda não tinham entrada: cabeçalhos de página, secções, KPIs, gráficos e tabelas.
    function reveals() {
        var targets = gsap.utils.toArray(REVEAL);

        if (!targets.length) {
            return;
        }

        ScrollTrigger.batch(targets, {
            start: 'top 92%',
            once: true,
            onEnter: function (batch) {
                gsap.fromTo(
                    batch,
                    { opacity: 0, y: 22 },
                    {
                        opacity: 1,
                        y: 0,
                        duration: 0.6,
                        stagger: 0.08,
                        overwrite: true,
                        clearProps: 'transform',
                    }
                );

                batch.forEach(function (el) {
                    el.querySelectorAll('.value').forEach(countUp);
                });
            },
        });
    }

    // Números dos KPIs: "1 234,50 €" conta de 0 até ao valor, com o mesmo formato.
    // No fim volta ao texto original, para o valor mostrado ser sempre o que o servidor enviou.
    function countUp(el) {
        if (el.dataset.counted) {
            return;
        }

        el.dataset.counted = '1';

        var original = el.textContent;
        var match = original.trim().match(/^(\d[\d\s .]*)(?:,(\d+))?(.*)$/);

        if (!match) {
            return;
        }

        var whole = match[1].replace(/[\s .]/g, '');
        var decimals = match[2] ? match[2].length : 0;
        var target = parseFloat(whole + (decimals ? '.' + match[2] : ''));
        var suffix = match[3];

        if (!isFinite(target) || target === 0) {
            return;
        }

        var counter = { value: 0 };

        function format(n) {
            var parts = n.toFixed(decimals).split('.');
            parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
            return parts.join(',') + suffix;
        }

        gsap.to(counter, {
            value: target,
            duration: 1.1,
            ease: 'power2.out',
            onUpdate: function () { el.textContent = format(counter.value); },
            onComplete: function () { el.textContent = original; },
        });
    }
})();
