@extends('layouts.barbearia')

@section('title', 'Corte certo, à hora marcada')

@section('content')
<div class="wrap">
    <section class="hero" aria-labelledby="titulo">
        <div>
            <span class="hero-eyebrow" data-hero-anim>
                <span class="hero-eyebrow__dot" aria-hidden="true"></span>
                Corte, barba &amp; precisão
            </span>

            <h1 id="titulo" data-hero-anim>Corte certo, à hora marcada</h1>
            <p class="lead" data-hero-anim>
                Cabelo, barba e fade com barbeiros que conhecem o ofício.
                Escolha o serviço e reserve o seu lugar em menos de um minuto.
            </p>
            <div class="actions" data-hero-anim>
                @guest
                    <a class="btn btn-inline-icon" href="{{ route('login') }}">
                        <i data-lucide="calendar-check" class="icon" aria-hidden="true"></i>
                        Entrar para marcar
                    </a>
                @else
                    @if (auth()->user()->isClient())
                        <a class="btn btn-inline-icon" href="{{ route('appointments.create') }}">
                            <i data-lucide="calendar-check" class="icon" aria-hidden="true"></i>
                            Marcar horário
                        </a>
                    @elseif (auth()->user()->isBarber())
                        <a class="btn btn-inline-icon" href="{{ route('calendar.mine') }}">
                            <i data-lucide="calendar" class="icon" aria-hidden="true"></i>
                            Abrir calendário
                        </a>
                    @else
                        <a class="btn btn-inline-icon" href="{{ route('admin.dashboard') }}">
                            <i data-lucide="layout-dashboard" class="icon" aria-hidden="true"></i>
                            Abrir painel
                        </a>
                    @endif
                @endguest
                <a class="btn ghost btn-inline-icon" href="#servicos">
                    <i data-lucide="scissors" class="icon" aria-hidden="true"></i>
                    Ver serviços
                </a>
            </div>
        </div>

        <div class="stage" aria-hidden="true" data-stage>
            <div class="stage__floor"></div>

            <div class="stage__scene">
                <div class="pole-stage">
                    <div class="pole"></div>
                </div>

                @php
                    $orbit = [
                        ['maquina', 'Máquina e degradê'],
                        ['degrade', 'Textura e nuca'],
                        ['barba', 'Barba e contornos'],
                    ];
                @endphp

                <ul class="ring" style="--n: {{ count($orbit) }}">
                    @foreach ($orbit as $i => [$img, $label])
                        <li style="--i: {{ $i }}">
                            <figure class="shot">
                                <img
                                    src="{{ asset('img/barbearia/'.$img.'.jpg') }}"
                                    alt=""
                                    width="560"
                                    height="700"
                                    loading="eager"
                                    decoding="async"
                                >
                                <figcaption>{{ $label }}</figcaption>
                            </figure>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </section>

    <section class="section" id="servicos" aria-labelledby="servicos-titulo" data-reveal>
        <h2 id="servicos-titulo">Serviços e preços</h2>
        <p class="sub">Preços finais, com a duração de cada serviço.</p>

        @if ($services->isEmpty())
            <p class="empty">
                Ainda não há serviços disponíveis.
                @if (auth()->user()?->isAdmin())
                    <a href="{{ route('services.create') }}">Adicionar o primeiro serviço</a>
                @endif
            </p>
        @else
            <ul class="menu" data-stagger-group>
                @foreach ($services as $service)
                    <li data-stagger-item>
                        <a class="service-link" href="{{ route('services.show', $service) }}">
                            <span class="name-wrap">
                                <span class="name">{{ $service->name }}</span>
                                <span class="duration-pill">
                                    <i data-lucide="clock" class="icon icon--sm" aria-hidden="true"></i>
                                    {{ $service->duration_minutes }} min
                                </span>
                            </span>
                            <span class="price">{{ number_format($service->price, 2, ',', ' ') }} €</span>
                            <span class="meta">
                                @if ($service->description)
                                    {{ \Illuminate\Support\Str::limit($service->description, 95) }}
                                @else
                                    Ver detalhes e fotografias do serviço
                                @endif
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>

            <p class="more">
                <a class="btn ghost small btn-inline-icon" href="{{ route('services.index') }}">
                    Ver todos os serviços
                    <i data-lucide="arrow-right" class="icon icon--sm" aria-hidden="true"></i>
                </a>
            </p>
        @endif
    </section>

    @php
        $galleryItems = collect([
            ['src' => asset('img/barbearia/maquina.jpg'), 'title' => 'Máquina e degradê', 'tag' => 'Precisão'],
            ['src' => asset('img/barbearia/degrade.jpg'), 'title' => 'Textura e acabamento de nuca', 'tag' => 'Fade'],
            ['src' => asset('img/barbearia/barba.jpg'), 'title' => 'Barba desenhada e toalha quente', 'tag' => 'Barba'],
        ]);

        $serviceFolders = [
            'haircut' => 'Corte Clássico',
            'fade' => 'Degradê & Fade',
            'beard' => 'Barba',
            'hair-and-beard' => 'Cabelo & Barba',
        ];
        $allowedExt = ['jpg', 'jpeg', 'png', 'webp', 'avif'];

        foreach ($serviceFolders as $folder => $tagLabel) {
            $dir = public_path('img/servicos/'.$folder);
            if (is_dir($dir)) {
                foreach (\Illuminate\Support\Facades\File::files($dir) as $file) {
                    if (in_array(strtolower($file->getExtension()), $allowedExt, true)) {
                        $galleryItems->push([
                            'src' => asset('img/servicos/'.$folder.'/'.$file->getFilename()),
                            'title' => $tagLabel,
                            'tag' => $tagLabel,
                        ]);
                    }
                }
            }
        }
    @endphp

    @if ($galleryItems->isNotEmpty())
        <section class="section" id="galeria" aria-labelledby="galeria-titulo" data-reveal>
            <div class="gallery-head">
                <div>
                    <h2 id="galeria-titulo">Galeria da bancada</h2>
                    <p class="sub">Cortes, degradês e acabamentos feitos na nossa cadeira.</p>
                </div>

                <div class="gallery-controls">
                    <button type="button" class="c3d__btn gallery-nav--prev" aria-label="Fotografia anterior">
                        <i data-lucide="arrow-left" class="icon" aria-hidden="true"></i>
                    </button>
                    <button type="button" class="c3d__btn gallery-nav--next" aria-label="Fotografia seguinte">
                        <i data-lucide="arrow-right" class="icon" aria-hidden="true"></i>
                    </button>
                </div>
            </div>

            <div class="swiper gallery-swiper" data-gallery-swiper>
                <div class="swiper-wrapper">
                    @foreach ($galleryItems as $idx => $item)
                        <div class="swiper-slide">
                            <figure class="gallery-card">
                                <div class="gallery-card__media">
                                    <img
                                        src="{{ $item['src'] }}"
                                        alt="{{ $item['title'] }}"
                                        width="560"
                                        height="700"
                                        loading="{{ $idx < 3 ? 'eager' : 'lazy' }}"
                                        decoding="async"
                                    >
                                </div>
                                <figcaption class="gallery-card__caption">
                                    <span>{{ $item['title'] }}</span>
                                    <span class="gallery-card__tag">{{ $item['tag'] }}</span>
                                </figcaption>
                            </figure>
                        </div>
                    @endforeach
                </div>
                <div class="swiper-pagination"></div>
            </div>
        </section>
    @endif

    <section class="section" aria-labelledby="como-titulo" data-reveal>
        <h2 id="como-titulo">Como marcar</h2>
        <p class="sub">Três passos, sem telefonemas.</p>

        <ol class="steps" data-stagger-group>
            <li data-stagger-item>
                <strong>Escolha o serviço</strong>
                <span>Veja a duração e o preço antes de decidir.</span>
            </li>
            <li data-stagger-item>
                <strong>Escolha o horário</strong>
                <span>Só aparecem as horas em que há barbeiro livre.</span>
            </li>
            <li data-stagger-item>
                <strong>Confirme e pague</strong>
                <span>Pague online e receba a confirmação da marcação.</span>
            </li>
        </ol>
    </section>
</div>
@endsection
