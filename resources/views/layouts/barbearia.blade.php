<!DOCTYPE html>
<html lang="{{ app()->getLocale() === 'en' ? 'en' : 'pt' }}" data-locale="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1, viewport-fit=cover"
    >

    <title>
        @yield('title') · Barbearia
    </title>

    <meta
        name="description"
        content="@yield(
            'description',
            'Cortes, barba e cuidados. Escolha o serviço e marque a sua visita online.'
        )"
    >

    <link rel="preconnect" href="https://fonts.bunny.net">

    <link
        href="https://fonts.bunny.net/css?family=archivo:400,500,700,800&display=swap"
        rel="stylesheet"
    >

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.css"
    >

    <link
        rel="stylesheet"
        href="{{ asset('css/barbearia.css') }}"
    >

    @stack('head')
</head>

<body class="{{ request()->routeIs('admin.*', 'barber.*', 'calendar.*') ? 'is-admin-area' : '' }}">

    {{-- =====================================================
        TOPBAR
    ====================================================== --}}
    <header class="site-header">

        <div class="wrap topbar">

            <a
                class="brand"
                href="{{ route('home') }}"
            >
                <span class="brand__pole" aria-hidden="true"></span>
                Barbearia
            </a>

            @php
                $u = auth()->user();
                $links = [];


                if ($u?->isClient()) {
                    $links[] = ['Marcações', route('appointments.index'), 'appointments.*'];
                    $links[] = ['Subscrição', route('subscriptions.show'), 'subscriptions.*'];
                    $links[] = ['Pagamentos', route('payments.index'), 'payments.*'];
                    $links[] = ['Avaliações', route('reviews.index'), 'reviews.*'];
                } elseif ($u?->isBarber()) {
                    $links[] = ['Calendário', route('calendar.mine'), 'calendar.*'];
                    $links[] = ['Marcações', route('appointments.index'), 'appointments.*'];
                } elseif ($u?->isAdmin()) {
                    $links = [
                        ['Painel', route('admin.dashboard'), 'admin.dashboard'],
                        ['Barbeiros', route('admin.barbers.index'), 'admin.barbers.*'],
                        ['Contas', route('admin.users.index'), 'admin.users.*'],
                        ['Serviços', route('services.index'), 'services.*'],
                        ['Subscrições', route('admin.subscriptions.index'), 'admin.subscription*'],
                        ['Marcações', route('appointments.index'), 'appointments.*'],
                        ['Pagamentos', route('payments.index'), 'payments.*'],
                        ['Avaliações', route('reviews.index'), 'reviews.*'],
                    ];
                }
            @endphp
            @if (count($links))
                <nav aria-label="Principal">
                    @foreach ($links as [$label, $url, $pattern])
                        <a
                            href="{{ $url }}"
                            @if (request()->routeIs($pattern))
                                aria-current="page"
                            @endif
                        >
                            {{ $label }}
                        </a>
                    @endforeach
                </nav>
            @endif

            <div class="language-switch" aria-label="Idioma">
                <a href="{{ route('locale.switch', 'pt') }}" class="{{ app()->getLocale() === 'pt' ? 'is-active' : '' }}" hreflang="pt" title="Português">PT</a>
                <a href="{{ route('locale.switch', 'en') }}" class="{{ app()->getLocale() === 'en' ? 'is-active' : '' }}" hreflang="en" title="English">EN</a>
            </div>


            {{-- CONTA --}}
            <div class="account">

                @auth

                    @php
                        $roleLabel = $u->isAdmin() ? 'Administração' : ($u->isBarber() ? 'Barbeiro' : 'Cliente');
                        $initials = \Illuminate\Support\Str::of($u->name)
                            ->explode(' ')->filter()->take(2)
                            ->map(fn ($w) => \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($w, 0, 1)))
                            ->implode('');
                    @endphp

                    @if ($u->isBarber() && Route::has('calendar.appointments.create'))
                        <a class="btn small topbar-cta btn-inline-icon" href="{{ route('calendar.appointments.create') }}">
                            <i data-lucide="calendar-plus" class="icon icon--sm" aria-hidden="true"></i>
                            Nova marcação
                        </a>
                    @else
                        <a class="btn small topbar-cta btn-inline-icon" href="{{ route('appointments.create') }}">
                            <i data-lucide="calendar-check" class="icon icon--sm" aria-hidden="true"></i>
                            Marcar horário
                        </a>
                    @endif

                    <span class="who">
                        <span class="avatar" aria-hidden="true">{{ $initials }}</span>
                        <span class="who__text">
                            <span class="who__name">{{ $u->name }}</span>
                            <span class="who__role">{{ $roleLabel }}</span>
                        </span>
                    </span>

                    <a class="link" href="{{ route('profile.edit') }}">Conta</a>

                    <form
                        action="{{ route('logout') }}"
                        method="POST"
                    >
                        @csrf

                        <button
                            class="link"
                            type="submit"
                        >
                            Sair
                        </button>
                    </form>

                @else

                    <a
                        class="btn small ghost"
                        href="{{ route('login') }}"
                    >
                        Entrar
                    </a>

                    <a class="btn small topbar-cta btn-inline-icon" href="{{ route('appointments.create') }}">
                        <i data-lucide="calendar-check" class="icon icon--sm" aria-hidden="true"></i>
                        Marcar horário
                    </a>

                @endauth

            </div>

        </div>

    </header>


    {{-- =====================================================
        SUBNAV DO BARBEIRO
    ====================================================== --}}
    @auth

        @if (auth()->user()->isBarber())

            <nav
                class="barber-subnav"
                aria-label="Área de trabalho do barbeiro"
            >

                <div class="wrap barber-subnav__inner">

                    <span class="barber-subnav__tag">
                        <i data-lucide="scissors" class="icon icon--sm" aria-hidden="true"></i>
                        BANCADA
                    </span>

                    <div class="barber-subnav__links">

                        @if (Route::has('barber.dashboard'))
                            <a
                                href="{{ route('barber.dashboard') }}"
                                class="
                                    barber-subnav__link
                                    {{ request()->routeIs('barber.dashboard')
                                        ? 'is-active'
                                        : '' }}
                                "
                            >
                                Dashboard
                            </a>
                        @endif


                        <a
                            href="{{ route('calendar.mine') }}"
                            class="
                                barber-subnav__link
                                {{ request()->routeIs('calendar.*')
                                    ? 'is-active'
                                    : '' }}
                            "
                        >
                            Calendário
                        </a>


                        <a
                            href="{{ route('appointments.index') }}"
                            class="
                                barber-subnav__link
                                {{ request()->routeIs('appointments.*')
                                    ? 'is-active'
                                    : '' }}
                            "
                        >
                            Marcações
                        </a>


                        @if (Route::has('barber.availability'))
                            <a
                                href="{{ route('barber.availability') }}"
                                class="
                                    barber-subnav__link
                                    {{ request()->routeIs('barber.availability*')
                                        ? 'is-active'
                                        : '' }}
                                "
                            >
                                Disponibilidade
                            </a>
                        @endif


                        @if (Route::has('barber.services'))
                            <a
                                href="{{ route('barber.services') }}"
                                class="
                                    barber-subnav__link
                                    {{ request()->routeIs('barber.services')
                                        ? 'is-active'
                                        : '' }}
                                "
                            >
                                Serviços
                            </a>
                        @endif


                        @if (Route::has('barber.reviews'))
                            <a
                                href="{{ route('barber.reviews') }}"
                                class="
                                    barber-subnav__link
                                    {{ request()->routeIs('barber.reviews')
                                        ? 'is-active'
                                        : '' }}
                                "
                            >
                                Avaliações
                            </a>
                        @endif

                    </div>

                </div>

            </nav>

        @endif

    @endauth


    {{-- =====================================================
        CONTEÚDO
    ====================================================== --}}
    <main>
        @yield('content')
    </main>


    {{-- =====================================================
        FOOTER
    ====================================================== --}}
    <footer class="site-footer">

        <div class="wrap">

            <span>
                &copy;
                {{ date('Y') }}
                Barbearia
            </span>


            {{-- CLIENTE --}}
            @auth

                @if (auth()->user()->can('create', \App\Models\Appointment::class))

                    <a href="{{ route('appointments.create') }}">
                        Marcar horário
                    </a>

                @elseif (
                    auth()->user()->isBarber() &&
                    Route::has('calendar.appointments.create')
                )

                    <a href="{{ route('calendar.appointments.create') }}">
                        Adicionar à agenda
                    </a>

                @endif

            {{-- VISITANTE --}}
            @else

                <a href="{{ route('login') }}">
                    Entrar para marcar
                </a>

            @endauth

            <a href="{{ route('privacidade') }}">
                Política de Privacidade
            </a>

        </div>

    </footer>


    {{-- =====================================================
        CTA FIXO MOBILE
    ====================================================== --}}
    @auth

        @if (
            (auth()->user()->can('create', \App\Models\Appointment::class)) &&
            ! request()->routeIs('appointments.create')
        )

            <a
                class="btn sticky-cta"
                href="{{ route('appointments.create') }}"
            >
                Marcar horário
            </a>

        @elseif (
            auth()->user()->isBarber() &&
            Route::has('calendar.appointments.create') &&
            ! request()->routeIs('calendar.appointments.create')
        )

            <a
                class="btn sticky-cta"
                href="{{ route('calendar.appointments.create') }}"
            >
                Adicionar marcação
            </a>

        @endif

    @endauth


    {{-- Bibliotecas leves carregadas em defer (sem bloquear renderização) --}}
    <script src="https://cdn.jsdelivr.net/npm/gsap@3.12.7/dist/gsap.min.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/gsap@3.12.7/dist/ScrollTrigger.min.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/lenis@1.1.20/dist/lenis.min.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/lucide@0.469.0/dist/umd/lucide.min.js" defer></script>

    <script
        src="{{ asset('js/barbearia.js') }}"
        defer
    ></script>

    <script
        src="{{ asset('js/carousel3d.js') }}"
        defer
    ></script>

    @if (app()->getLocale() === 'en')
        <script>
            window.BarbeariaTranslations = @json(app('translator')->getLoader()->load('en', '*', '*'));
        </script>

        <script
            src="{{ asset('js/site-translator.js') }}"
            defer
        ></script>
    @endif

    @stack('scripts')

</body>
</html>
