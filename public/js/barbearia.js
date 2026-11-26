/* ==========================================================================
   Barbearia — Interações, Animações (GSAP + ScrollTrigger), Lenis & Lucide
   Respeita integralmente prefers-reduced-motion e preserva toda a lógica.
   ========================================================================== */

(function () {
    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const canHover = window.matchMedia('(hover: hover) and (pointer: fine)').matches;

    // 0. Inicializar ícones Lucide (se disponíveis via CDN ou Vite)
    function initIcons() {
        if (window.lucide && typeof window.lucide.createIcons === 'function') {
            window.lucide.createIcons();
        } else if (window.LucideIcons && typeof window.LucideIcons.createIcons === 'function') {
            window.LucideIcons.createIcons({ icons: window.LucideIcons.icons });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initIcons);
    } else {
        initIcons();
    }

    // 1. Atribuir inclinação 3D discreta a cartões e blocos de dados
    document.querySelectorAll('.card, .detail, .barber-stat-card, .stat-placard').forEach(function (el) {
        if (!el.hasAttribute('data-tilt') && !el.hasAttribute('data-no-tilt')) {
            el.setAttribute('data-tilt', '');
            el.setAttribute('data-tilt-max', '6');
        }
    });

    // 2. Palco 3D da página inicial: a cena segue o rato com profundidade
    (function initHeroStage() {
        const stage = document.querySelector('[data-stage]');
        if (!stage || prefersReducedMotion) return;

        let frame = null;
        let timer = null;

        function move(x, y) {
            if (frame) return;
            frame = requestAnimationFrame(function () {
                frame = null;
                const box = stage.getBoundingClientRect();
                const px = Math.max(-1, Math.min(1, ((x - box.left) / box.width - 0.5) * 2));
                const py = Math.max(-1, Math.min(1, ((y - box.top) / box.height - 0.5) * 2));

                stage.classList.add('is-moving');
                stage.style.setProperty('--px', px.toFixed(3));
                stage.style.setProperty('--py', py.toFixed(3));

                clearTimeout(timer);
                timer = setTimeout(function () {
                    stage.classList.remove('is-moving');
                }, 120);
            });
        }

        window.addEventListener('pointermove', function (event) {
            move(event.clientX, event.clientY);
        }, { passive: true });

        window.addEventListener('pointerleave', function () {
            stage.style.setProperty('--px', '0');
            stage.style.setProperty('--py', '0');
        });
    })();

    // 3. Inclinação 3D ao passar o rato (apenas desktop com ponteiro fino e sem reduced-motion)
    (function initCardTilt() {
        if (!canHover || prefersReducedMotion) return;

        document.querySelectorAll('[data-tilt]').forEach(function (el) {
            const max = parseFloat(el.getAttribute('data-tilt-max')) || 6;
            let frame = null;

            function reset() {
                el.classList.remove('is-tilting');
                el.style.setProperty('--rx', '0deg');
                el.style.setProperty('--ry', '0deg');
            }

            el.addEventListener('pointermove', function (event) {
                if (frame) return;
                frame = requestAnimationFrame(function () {
                    frame = null;
                    const box = el.getBoundingClientRect();
                    const x = (event.clientX - box.left) / box.width - 0.5;
                    const y = (event.clientY - box.top) / box.height - 0.5;

                    el.classList.add('is-tilting');
                    el.style.setProperty('--mx', ((x + 0.5) * 100).toFixed(0) + '%');
                    el.style.setProperty('--my', ((y + 0.5) * 100).toFixed(0) + '%');
                    el.style.setProperty('--rx', (-y * max).toFixed(2) + 'deg');
                    el.style.setProperty('--ry', (x * max).toFixed(2) + 'deg');
                });
            });

            el.addEventListener('pointerleave', reset);
            el.addEventListener('blur', reset, true);
        });
    })();

    // 4. Lenis Smooth Scroll (apenas nas páginas públicas e se o utilizador não pedir movimento reduzido)
    (function initLenis() {
        if (prefersReducedMotion || typeof window.Lenis === 'undefined') return;
        if (document.body.classList.contains('is-admin-area')) return;

        const lenis = new window.Lenis({
            duration: 1.05,
            easing: function (t) { return Math.min(1, 1.001 - Math.pow(2, -10 * t)); },
            smoothWheel: true,
            wheelMultiplier: 0.95,
            touchMultiplier: 1.5
        });

        window.__barbeariaLenis = lenis;

        if (window.gsap && window.ScrollTrigger) {
            lenis.on('scroll', window.ScrollTrigger.update);
            window.gsap.ticker.add(function (time) {
                lenis.raf(time * 1000);
            });
            window.gsap.ticker.lagSmoothing(0);
        } else {
            function raf(time) {
                lenis.raf(time);
                requestAnimationFrame(raf);
            }
            requestAnimationFrame(raf);
        }

        // Suporte suave para âncoras internas (#servicos, #galeria, etc.)
        document.querySelectorAll('a[href^="#"]').forEach(function (anchor) {
            anchor.addEventListener('click', function (e) {
                const targetId = anchor.getAttribute('href');
                if (!targetId || targetId === '#') return;
                const target = document.querySelector(targetId);
                if (target) {
                    e.preventDefault();
                    lenis.scrollTo(target, { offset: -84 });
                }
            });
        });
    })();

    // 5. GSAP + ScrollTrigger (entradas subtis, revelação de secções e parallax discreto)
    (function initGsapAnimations() {
        if (prefersReducedMotion || typeof window.gsap === 'undefined') return;

        const gsap = window.gsap;
        const ScrollTrigger = window.ScrollTrigger;
        if (ScrollTrigger) {
            gsap.registerPlugin(ScrollTrigger);
        }

        // Hero entrance (Welcome)
        const heroEl = document.querySelector('.hero');
        if (heroEl) {
            const heroTargets = heroEl.querySelectorAll('[data-hero-anim]');
            if (heroTargets.length) {
                gsap.from(heroTargets, {
                    y: 22,
                    opacity: 0,
                    duration: 0.72,
                    stagger: 0.1,
                    ease: 'power3.out',
                    clearProps: 'transform,opacity'
                });
            }

            const heroStage = heroEl.querySelector('[data-stage]');
            if (heroStage) {
                gsap.from(heroStage, {
                    scale: 0.95,
                    opacity: 0,
                    duration: 0.85,
                    delay: 0.15,
                    ease: 'power3.out',
                    clearProps: 'transform,opacity'
                });

                if (ScrollTrigger) {
                    gsap.to(heroStage, {
                        yPercent: -6,
                        ease: 'none',
                        scrollTrigger: {
                            trigger: heroEl,
                            start: 'top top',
                            end: 'bottom top',
                            scrub: 0.6
                        }
                    });
                }
            }
        }

        // Cabeçalho de páginas internas
        const pageHead = document.querySelector('.page-head');
        if (pageHead && !heroEl) {
            gsap.from(pageHead, {
                y: 14,
                opacity: 0,
                duration: 0.5,
                ease: 'power2.out',
                clearProps: 'transform,opacity'
            });
        }

        // Revelação progressiva ao fazer scroll
        if (ScrollTrigger) {
            gsap.utils.toArray('[data-reveal]').forEach(function (section) {
                gsap.from(section, {
                    y: 24,
                    opacity: 0,
                    duration: 0.65,
                    ease: 'power2.out',
                    clearProps: 'transform,opacity',
                    scrollTrigger: {
                        trigger: section,
                        start: 'top 86%',
                        once: true
                    }
                });
            });

            // Itens em grelha (serviços, passos, KPIs)
            document.querySelectorAll('[data-stagger-group]').forEach(function (group) {
                const items = group.querySelectorAll('[data-stagger-item]');
                if (!items.length) return;

                gsap.from(items, {
                    y: 18,
                    opacity: 0,
                    duration: 0.52,
                    stagger: 0.065,
                    ease: 'power2.out',
                    clearProps: 'transform,opacity',
                    scrollTrigger: {
                        trigger: group,
                        start: 'top 88%',
                        once: true
                    }
                });
            });
        }
    })();

    // 6. Galeria da página inicial com Swiper.js
    (function initHomeGallerySwiper() {
        const galleryEl = document.querySelector('[data-gallery-swiper]');
        if (!galleryEl || typeof window.Swiper === 'undefined') return;

        const modules = window.SwiperModules
            ? [window.SwiperModules.Navigation, window.SwiperModules.Pagination, window.SwiperModules.Keyboard, window.SwiperModules.Autoplay]
            : undefined;

        new window.Swiper(galleryEl, {
            modules: modules,
            slidesPerView: 1.15,
            spaceBetween: 18,
            grabCursor: true,
            keyboard: { enabled: true },
            autoplay: prefersReducedMotion ? false : {
                delay: 4800,
                disableOnInteraction: true,
                pauseOnMouseEnter: true
            },
            pagination: {
                el: galleryEl.querySelector('.swiper-pagination'),
                clickable: true
            },
            navigation: {
                nextEl: galleryEl.querySelector('.gallery-nav--next'),
                prevEl: galleryEl.querySelector('.gallery-nav--prev')
            },
            breakpoints: {
                640: { slidesPerView: 2.1, spaceBetween: 20 },
                1024: { slidesPerView: 3, spaceBetween: 24 }
            }
        });
    })();

    // 7. DOMContentLoaded: Walk-in toggles, Availability toggles e Feedback em formulários
    document.addEventListener('DOMContentLoaded', function () {
        // 7a. Alternância "Já tem conta" vs "Sem conta (walk-in)" (suporta ambos os formatos de markup)
        const bookingRadios = document.querySelectorAll('[data-booking-toggle], input[name="client_type"]');
        const existingSection = document.getElementById('section-existing-customer');
        const walkinSection = document.getElementById('section-walkin-customer');

        if (bookingRadios.length && existingSection && walkinSection) {
            const customerSelect = document.getElementById('customer_id');
            const walkinName = document.getElementById('walkin_name') || document.getElementById('walk_in_name');
            const walkinPhone = document.getElementById('walkin_phone') || document.getElementById('walk_in_phone');

            const syncBookingFields = function () {
                const checked = document.querySelector('[data-booking-toggle]:checked, input[name="client_type"]:checked');
                const selected = checked ? checked.value : 'existing';
                const isWalkin = selected === 'walkin' || selected === 'walk_in';

                existingSection.classList.toggle('is-hidden', isWalkin);
                walkinSection.classList.toggle('is-hidden', !isWalkin);

                if (customerSelect) customerSelect.disabled = isWalkin;
                if (walkinName) walkinName.disabled = !isWalkin;
                if (walkinPhone) walkinPhone.disabled = !isWalkin;
            };

            bookingRadios.forEach(function (radio) {
                radio.addEventListener('change', syncBookingFields);
            });
            syncBookingFields();
        }

        // 7b. Alternância "Dia inteiro" nos bloqueios de horário
        const allDayCheckbox = document.querySelector('[data-all-day-toggle]');
        const timeFieldsWrap = document.getElementById('block-time-fields');

        if (allDayCheckbox && timeFieldsWrap) {
            const timeInputs = timeFieldsWrap.querySelectorAll('input[type="time"]');
            const syncAllDay = function () {
                const isAllDay = allDayCheckbox.checked;
                timeFieldsWrap.classList.toggle('is-hidden', isAllDay);
                timeFieldsWrap.hidden = isAllDay;
                timeInputs.forEach(function (input) {
                    if (isAllDay) {
                        input.dataset.prev = input.value;
                    } else if (input.dataset.prev) {
                        input.value = input.dataset.prev;
                    }
                    input.disabled = isAllDay;
                });
            };

            allDayCheckbox.addEventListener('change', syncAllDay);
            syncAllDay();
        }

        // 7c. Dias da semana: ligar/desligar horas conforme o interruptor
        document.querySelectorAll('[data-day-row]').forEach(function (row) {
            const toggle = row.querySelector('[data-day-toggle]');
            const times = row.querySelectorAll('input[type="time"]');

            if (!toggle) return;

            const syncDay = function () {
                row.classList.toggle('is-on', toggle.checked);
                times.forEach(function (input) {
                    input.disabled = !toggle.checked;
                });
            };

            toggle.addEventListener('change', syncDay);
            syncDay();
        });

        // 7d. Feedback visual imediato ao submeter formulários de ação/criação (previne duplo clique)
        document.querySelectorAll('form[data-submit-feedback]').forEach(function (form) {
            form.addEventListener('submit', function () {
                const submitBtn = form.querySelector('button[type="submit"]');
                if (!submitBtn || submitBtn.classList.contains('is-submitting')) return;

                submitBtn.classList.add('is-submitting');
                submitBtn.setAttribute('aria-busy', 'true');
                const label = submitBtn.getAttribute('data-loading-text');
                if (label) {
                    submitBtn.dataset.originalHtml = submitBtn.innerHTML;
                    submitBtn.innerHTML = '<span class="btn-spinner" aria-hidden="true"></span> ' + label;
                }
            });
        });
    });
})();
