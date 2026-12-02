{{-- =====================================================================
     PAGE SERVICES AUTONOME — catalogue complet des services ONPC
     Hero + services redessinés + bientôt + CTA final.
     Accessible en direct : /service
     ===================================================================== --}}
@section('title', __('services.title'))

<x-app-layout>

    {{-- ===========================================================
         HERO — bleu nuit institutionnel, filigrane + décor
         =========================================================== --}}
    <section class="svc-hero relative overflow-hidden no-print">
        {{-- Filigrane emblème --}}
        <img src="/images/logo.png" alt="" aria-hidden="true"
             class="pointer-events-none absolute -top-8 -end-20 w-[28rem] max-w-none opacity-[0.06] select-none" />

        <div class="relative max-w-7xl mx-auto px-4 sm:px-6 py-14 sm:py-20 lg:py-24">
            <div class="max-w-3xl" data-reveal>
                {{-- Fil d'Ariane --}}
                <nav aria-label="Breadcrumb" class="mb-5">
                    <ol class="flex items-center gap-2 text-body-sm text-inverse-on-surface/70 flex-wrap">
                        <li>
                            <a href="{{ url('/') }}" class="inline-flex items-center gap-1.5 hover:text-inverse-on-surface transition-colors">
                                <span class="material-symbols-outlined text-[16px]" aria-hidden="true">home</span>
                                {{ __('nav.home') }}
                            </a>
                        </li>
                        <li aria-hidden="true" class="opacity-50">/</li>
                        <li class="text-inverse-on-surface font-semibold" aria-current="page">{{ __('nav.services') }}</li>
                    </ol>
                </nav>

                <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded border border-inverse-on-surface/20 bg-inverse-on-surface/5 text-xs font-bold uppercase tracking-wider text-inverse-on-surface/80 mb-5">
                    <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse" aria-hidden="true"></span>
                    {{ __('services.kicker') }}
                </div>

                <h1 class="text-display-hero-mobile sm:text-display-hero text-inverse-on-surface uppercase tracking-tight mb-5">
                    {{ __('services.title') }}
                </h1>

                <div class="h-1.5 w-16 bg-primary-container rounded-full mb-6" aria-hidden="true"></div>

                <p class="text-body-lg text-inverse-on-surface/80 max-w-2xl leading-relaxed mb-8">
                    {{ __('services.subtitle') }}
                </p>

                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 sm:gap-4">
                    <a href="#services" class="ui-btn-primary w-full sm:w-auto px-8 py-3.5 text-body-md">
                        {{ __('services.view_all') }}
                    </a>
                    <a href="{{ url('/') }}" class="inline-flex w-full sm:w-auto items-center justify-center gap-2 px-8 py-3.5 rounded border border-inverse-on-surface/25 text-inverse-on-surface font-bold hover:bg-inverse-on-surface/10 transition-colors">
                        <span class="material-symbols-outlined text-[18px] rtl:-scale-x-100" aria-hidden="true">arrow_back</span>
                        {{ __('nav.home') }}
                    </a>
                </div>

                {{-- Chiffres clés rapides --}}
                <div class="mt-10 pt-7 border-t border-inverse-on-surface/15 grid grid-cols-3 gap-4 max-w-xl">
                    <div>
                        <p class="text-2xl sm:text-3xl font-black tabular-nums text-inverse-on-surface">{{ \App\Support\ServiceCatalog::count() }}</p>
                        <p class="text-[11px] font-bold uppercase tracking-wider text-inverse-on-surface/60 mt-1">{{ __('stats.services') }}</p>
                    </div>
                    <div>
                        <p class="text-2xl sm:text-3xl font-black tabular-nums text-inverse-on-surface">24h</p>
                        <p class="text-[11px] font-bold uppercase tracking-wider text-inverse-on-surface/60 mt-1">{{ __('services.free') }} / {{ __('services.paid') }}</p>
                    </div>
                    <div>
                        <p class="text-2xl sm:text-3xl font-black tabular-nums text-inverse-on-surface">100%</p>
                        <p class="text-[11px] font-bold uppercase tracking-wider text-inverse-on-surface/60 mt-1">{{ __('home.trust_online') }}</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- ===========================================================
         SERVICES — grille complète redessinée
         =========================================================== --}}
    <x-services-showcase :showViewAll="false" />

    {{-- ===========================================================
         COMMENT ÇA MARCHE — 3 étapes compactes
         =========================================================== --}}
    <section class="py-12 sm:py-16 no-print bg-surface-container-low border-y border-surface-dim" aria-label="{{ __('home.steps_title') }}">
        <div class="max-w-7xl mx-auto px-4 sm:px-6">
            <div class="text-center max-w-2xl mx-auto mb-10" data-reveal>
                <h2 class="text-headline-md sm:text-headline-lg text-on-surface tracking-tight mb-3">{{ __('home.steps_title') }}</h2>
                <p class="text-body-md text-secondary">{{ __('home.steps_subtitle') }}</p>
            </div>

            <ol class="grid sm:grid-cols-3 gap-4 sm:gap-6 list-none">
                <li class="relative flex items-start gap-4 rounded-lg border border-surface-dim bg-surface-container-lowest p-5 shadow-[0_1px_2px_rgba(19,27,46,0.05)]" data-reveal style="--reveal-delay: 0ms;">
                    <span class="w-10 h-10 shrink-0 rounded-full bg-primary/10 text-primary inline-flex items-center justify-center font-black text-lg" aria-hidden="true">1</span>
                    <div>
                        <h3 class="text-headline-sm text-on-surface mb-1">{{ __('home.step1_title') }}</h3>
                        <p class="text-body-sm text-secondary leading-relaxed">{{ __('home.step1_desc') }}</p>
                    </div>
                </li>
                <li class="relative flex items-start gap-4 rounded-lg border border-surface-dim bg-surface-container-lowest p-5 shadow-[0_1px_2px_rgba(19,27,46,0.05)]" data-reveal style="--reveal-delay: 80ms;">
                    <span class="w-10 h-10 shrink-0 rounded-full bg-primary/10 text-primary inline-flex items-center justify-center font-black text-lg" aria-hidden="true">2</span>
                    <div>
                        <h3 class="text-headline-sm text-on-surface mb-1">{{ __('home.step2_title') }}</h3>
                        <p class="text-body-sm text-secondary leading-relaxed">{{ __('home.step2_desc') }}</p>
                    </div>
                </li>
                <li class="relative flex items-start gap-4 rounded-lg border border-surface-dim bg-surface-container-lowest p-5 shadow-[0_1px_2px_rgba(19,27,46,0.05)]" data-reveal style="--reveal-delay: 160ms;">
                    <span class="w-10 h-10 shrink-0 rounded-full bg-primary/10 text-primary inline-flex items-center justify-center font-black text-lg" aria-hidden="true">3</span>
                    <div>
                        <h3 class="text-headline-sm text-on-surface mb-1">{{ __('home.step3_title') }}</h3>
                        <p class="text-body-sm text-secondary leading-relaxed">{{ __('home.step3_desc') }}</p>
                    </div>
                </li>
            </ol>
        </div>
    </section>

    {{-- ===========================================================
         BANDE D'ACTION FINALE
         =========================================================== --}}
    <section class="cta-band relative overflow-hidden no-print">
        <div class="relative max-w-4xl mx-auto px-4 sm:px-6 py-12 sm:py-16 text-center" data-reveal>
            <h2 class="text-headline-md sm:text-headline-lg text-inverse-on-surface tracking-tight mb-4">
                {{ __('home.cta_title') }}
            </h2>
            <p class="text-body-lg text-inverse-on-surface/80 mb-8 max-w-2xl mx-auto leading-relaxed">
                {{ __('home.cta_text') }}
            </p>
            <div class="flex flex-col sm:flex-row items-center justify-center gap-3 sm:gap-4">
                @auth
                    <a href="{{ route('mes-demandes') }}" class="ui-btn-primary w-full sm:w-auto px-8 py-3.5 text-body-md">
                        {{ __('nav.my_requests') }}
                    </a>
                @else
                    <a href="{{ route('register') }}" class="ui-btn-primary w-full sm:w-auto px-8 py-3.5 text-body-md">
                        {{ __('register.submit') }}
                    </a>
                @endauth
                <a href="{{ url('/') }}" class="inline-flex w-full sm:w-auto items-center justify-center px-8 py-3.5 rounded border border-inverse-on-surface/25 text-inverse-on-surface font-bold hover:bg-inverse-on-surface/10 transition-colors">
                    {{ __('nav.home') }}
                </a>
            </div>
        </div>
    </section>
</x-app-layout>
