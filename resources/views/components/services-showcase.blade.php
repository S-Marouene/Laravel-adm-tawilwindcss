{{-- =====================================================================
     SERVICES SHOWCASE — grille de services redessinée (ui-ux-pro-max)
     Cartes riches : accent par service, icône, badge, CTA animé,
     révélation au scroll (stagger), effet spotlight, accessible + RTL.
     Réutilisable : page d'accueil (#services) + page autonome /service.
     ===================================================================== --}}
@props([
    'sectionId' => 'services',
    'showHeader' => true,
    'showViewAll' => false,
    'showUpcoming' => true,
    'compact' => false,
])

@php
    $services = \App\Support\ServiceCatalog::available();
    $upcomingServices = \App\Support\ServiceCatalog::upcoming();
    $serviceCount = count($services);
@endphp

<section id="{{ $sectionId }}" class="svc-section scroll-mt-24 {{ $compact ? 'svc-section--compact' : '' }}" aria-labelledby="{{ $sectionId }}-title">
    <div class="max-w-7xl mx-auto px-4 sm:px-6">

        @if ($showHeader)
            {{-- En-tête de section --}}
            <header class="svc-header" data-reveal>
                <div class="min-w-0">
                    <div class="flex items-center gap-3 mb-3">
                        <span class="h-px w-8 bg-primary" aria-hidden="true"></span>
                        <span class="text-label-caps text-primary uppercase">{{ __('services.kicker') }}</span>
                    </div>
                    <h2 id="{{ $sectionId }}-title" class="text-headline-md sm:text-headline-lg text-on-surface tracking-tight mb-3">
                        {{ __('services.subtitle') }}
                    </h2>
                    <p class="text-body-md text-secondary max-w-2xl">
                        {{ __('stats.services') }} — {{ __('services.count', ['count' => $serviceCount]) }}
                    </p>
                </div>
                @if ($showViewAll)
                    <a href="{{ route('service') }}" class="svc-viewall group">
                        <span>{{ __('services.view_all') }}</span>
                        <span class="material-symbols-outlined text-[18px] rtl:-scale-x-100 transition-transform duration-200 group-hover:translate-x-1 rtl:group-hover:-translate-x-1" aria-hidden="true">arrow_forward</span>
                    </a>
                @endif
            </header>
        @else
            <h2 id="{{ $sectionId }}-title" class="sr-only">{{ __('services.title') }}</h2>
        @endif

        {{-- Groupe 1 — services ouverts --}}
        <div class="flex items-center gap-2.5 mb-5 mt-8" data-reveal>
            <span class="material-symbols-outlined filled text-lg text-emerald-600" aria-hidden="true">check_circle</span>
            <h3 class="text-title-section text-on-surface uppercase">{{ __('services.available') }}</h3>
            <span class="h-px flex-1 bg-surface-dim" aria-hidden="true"></span>
            <span class="svc-count-badge">{{ $serviceCount }}</span>
        </div>

        <ul class="svc-grid" role="list">
            @foreach ($services as $service)
                <li class="svc-card-wrap"
                    data-reveal
                    style="--reveal-delay: {{ min($loop->index * 60, 420) }}ms;">
                    <a href="{{ route($service['route']) }}"
                       class="svc-card group"
                       style="--svc-accent: {{ $service['accent'] }}; --svc-accent-dark: {{ $service['accent_dark'] }};">
                        {{-- Barre d'accent supérieure --}}
                        <span class="svc-accent-bar" aria-hidden="true"></span>
                        {{-- Spotlight qui suit la souris --}}
                        <span class="svc-spotlight" aria-hidden="true"></span>

                        <div class="flex items-start justify-between gap-3 mb-4">
                            <span class="svc-icon-chip" aria-hidden="true">
                                <span class="material-symbols-outlined filled">{{ $service['icon'] }}</span>
                            </span>
                            <span class="svc-num" aria-hidden="true">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                        </div>

                        {{-- Badge statut --}}
                        <div class="mb-3">
                            @if ($service['badge'] === 'paid')
                                <span class="svc-badge svc-badge-paid">
                                    <span class="material-symbols-outlined" aria-hidden="true">payments</span>
                                    {{ __('services.paid') }}
                                </span>
                            @elseif ($service['badge'] === 'free')
                                <span class="svc-badge svc-badge-free">
                                    <span class="material-symbols-outlined" aria-hidden="true">check_circle</span>
                                    {{ __('services.free') }}
                                </span>
                            @else
                                <span class="svc-badge svc-badge-ok">
                                    <span class="svc-dot" aria-hidden="true"></span>
                                    {{ __('services.status_available') }}
                                </span>
                            @endif
                        </div>

                        <h3 class="svc-title">{{ __($service['name']) }}</h3>
                        <p class="svc-desc">{{ __($service['desc']) }}</p>

                        <span class="svc-cta">
                            <span>{{ __('services.access_service') }}</span>
                            <span class="material-symbols-outlined text-[18px] rtl:-scale-x-100" aria-hidden="true">arrow_forward</span>
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>

        @if ($showUpcoming && ! empty($upcomingServices))
            {{-- Groupe 2 — prochains services --}}
            <div class="flex items-center gap-2.5 mb-5 mt-12 sm:mt-14" data-reveal>
                <span class="material-symbols-outlined text-lg text-secondary" aria-hidden="true">schedule</span>
                <h3 class="text-title-section text-on-surface uppercase">{{ __('services.upcoming') }}</h3>
                <span class="h-px flex-1 bg-surface-dim" aria-hidden="true"></span>
            </div>

            <ul class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-3 sm:gap-4" role="list">
                @foreach ($upcomingServices as $service)
                    <li data-reveal style="--reveal-delay: {{ min($loop->index * 60, 300) }}ms;">
                        <div class="svc-upcoming"
                             style="--svc-accent: {{ $service['accent'] }}; --svc-accent-dark: {{ $service['accent_dark'] }};">
                            <span class="svc-icon-chip svc-icon-chip--muted" aria-hidden="true">
                                <span class="material-symbols-outlined filled">{{ $service['icon'] }}</span>
                            </span>
                            <div class="min-w-0">
                                <h3 class="text-body-md font-bold text-on-surface leading-snug mb-1">{{ __($service['name']) }}</h3>
                                <p class="text-[13px] text-secondary leading-relaxed line-clamp-2">{{ __($service['desc']) }}</p>
                                <span class="svc-badge svc-badge-soon mt-2">{{ __('services.coming_soon') }}</span>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</section>
