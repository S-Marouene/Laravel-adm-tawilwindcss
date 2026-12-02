<x-app-layout>
    {{-- ================================================================
         PAGE D'ACCUEIL — Portail Citoyen ONPC (design/landing.html)
         Héros clair institutionnel + numéros d'urgence + 3 étapes
         + services (disponibles / à venir) + statistiques + bande CTA
         ================================================================ --}}

    <!-- ===========================================================
         HERO — clair, sobre : le rouge reste un accent de marque
         =========================================================== -->
    <section class="hero-light relative overflow-hidden no-print">
        {{-- Emblème décoratif en filigrane --}}
        <img src="/images/logo.png" alt="" aria-hidden="true"
             class="pointer-events-none absolute -top-10 -end-24 w-[26rem] max-w-none opacity-[0.045] select-none dark:opacity-[0.06]" />

        <div class="relative max-w-7xl mx-auto px-4 sm:px-6 py-14 sm:py-20 lg:py-24">
            <div class="grid items-center gap-12 lg:grid-cols-12 lg:gap-14">

                {{-- Colonne texte --}}
                <div class="lg:col-span-7 text-center lg:text-start animate-fade-in">
                    <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded border border-surface-dim bg-surface-container-lowest text-xs font-bold uppercase tracking-wider text-on-surface-variant mb-6 shadow-sm">
                        <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse" aria-hidden="true"></span>
                        {{ __('home.kicker') }}
                    </div>

                    <h1 class="text-display-hero-mobile sm:text-display-hero text-on-surface uppercase tracking-tight mb-5">
                        {{ __('app.tagline') }}
                    </h1>

                    {{-- Accent de marque : filet rouge sous le titre --}}
                    <div class="h-1.5 w-16 bg-primary rounded-full mb-6 mx-auto lg:mx-0" aria-hidden="true"></div>

                    <p class="text-body-lg text-on-surface-variant max-w-2xl mx-auto lg:mx-0 mb-8 sm:mb-10 leading-relaxed">
                        {{ __('app.description') }}
                    </p>

                    {{-- Un seul CTA primaire + action secondaire --}}
                    <div class="flex flex-col sm:flex-row items-center lg:items-stretch justify-center lg:justify-start gap-3 sm:gap-4">
                        @auth
                            @if ($hasRequests)
                                <a href="{{ route('mes-demandes') }}" class="ui-btn-primary w-full sm:w-auto px-8 py-3.5 text-body-md">
                                    {{ __('nav.my_requests') }}
                                </a>
                                <a href="#services" class="ui-soft-button w-full sm:w-auto px-8 py-3.5 text-body-md">
                                    {{ __('nav.services') }}
                                </a>
                            @else
                                <a href="#services" class="ui-btn-primary w-full sm:w-auto px-8 py-3.5 text-body-md">
                                    {{ __('nav.services') }}
                                </a>
                            @endif
                        @else
                            <a href="{{ route('register') }}" class="ui-btn-primary w-full sm:w-auto px-8 py-3.5 text-body-md">
                                {{ __('register.submit') }}
                            </a>
                            <a href="{{ route('login') }}" class="ui-soft-button w-full sm:w-auto px-8 py-3.5 text-body-md">
                                {{ __('login.title') }}
                            </a>
                        @endauth
                    </div>

                    {{-- Gages de confiance --}}
                    <div class="mt-10 pt-7 border-t border-surface-dim/70 flex flex-col sm:flex-row items-center justify-center lg:justify-start gap-x-8 gap-y-3 text-start">
                        <div class="inline-flex items-center gap-2.5">
                            <span class="material-symbols-outlined filled text-xl text-primary" aria-hidden="true">verified_user</span>
                            <span class="text-body-sm text-on-surface-variant font-medium">{{ __('home.trust_official') }}</span>
                        </div>
                        <div class="inline-flex items-center gap-2.5">
                            <span class="material-symbols-outlined filled text-xl text-primary" aria-hidden="true">devices</span>
                            <span class="text-body-sm text-on-surface-variant font-medium">{{ __('home.trust_online') }}</span>
                        </div>
                        <div class="inline-flex items-center gap-2.5">
                            <span class="material-symbols-outlined filled text-xl text-primary" aria-hidden="true">timeline</span>
                            <span class="text-body-sm text-on-surface-variant font-medium">{{ __('home.trust_tracking') }}</span>
                        </div>
                    </div>
                </div>

                {{-- Colonne carte : numéros d'urgence (données officielles design/nouvelle.html) --}}
                <aside class="lg:col-span-5 w-full max-w-sm mx-auto lg:mx-0 lg:justify-self-end animate-fade-in delay-2">
                    <div class="relative rounded-lg border border-surface-dim bg-surface-container-lowest shadow-lg shadow-surface-dim/40 overflow-hidden">
                        <div class="h-1.5 bg-gradient-to-r from-primary via-primary-container to-transparent" aria-hidden="true"></div>

                        <div class="p-5 sm:p-6">
                            <div class="flex items-center gap-3 mb-4">
                                <span class="w-10 h-10 shrink-0 rounded flex items-center justify-center bg-error-container">
                                    <span class="material-symbols-outlined filled text-xl text-error" aria-hidden="true">emergency</span>
                                </span>
                                <div>
                                    <p class="text-headline-sm text-on-surface">{{ __('home.emergency_title') }}</p>
                                    <p class="text-body-sm text-secondary">{{ __('home.emergency_subtitle') }}</p>
                                </div>
                            </div>

                            <div class="space-y-2.5">
                                {{-- 198 — Protection Civile --}}
                                <div class="flex items-center justify-between gap-3 rounded border border-surface-dim bg-surface-container-low px-4 py-3">
                                    <span class="text-body-sm text-on-surface-variant font-semibold">{{ __('home.emergency_civil') }}</span>
                                    <a href="tel:198" class="num-ltr text-2xl font-black tabular-nums text-primary hover:text-primary-container transition-colors" aria-label="198 {{ __('home.emergency_civil') }}">198</a>
                                </div>
                                {{-- 190 — SAMU --}}
                                <div class="flex items-center justify-between gap-3 rounded border border-surface-dim bg-surface-container-low px-4 py-3">
                                    <span class="text-body-sm text-on-surface-variant font-semibold">{{ __('home.emergency_samu') }}</span>
                                    <a href="tel:190" class="num-ltr text-2xl font-black tabular-nums text-primary hover:text-primary-container transition-colors" aria-label="190 {{ __('home.emergency_samu') }}">190</a>
                                </div>
                                {{-- 197 — Police Secours --}}
                                <div class="flex items-center justify-between gap-3 rounded border border-surface-dim bg-surface-container-low px-4 py-3">
                                    <span class="text-body-sm text-on-surface-variant font-semibold">{{ __('home.emergency_police') }}</span>
                                    <a href="tel:197" class="num-ltr text-2xl font-black tabular-nums text-primary hover:text-primary-container transition-colors" aria-label="197 {{ __('home.emergency_police') }}">197</a>
                                </div>
                            </div>

                            <div class="mt-4 pt-4 border-t border-surface-dim flex items-center justify-between gap-3">
                                <span class="inline-flex items-center gap-2 text-body-sm text-secondary font-medium">
                                    <span class="material-symbols-outlined text-lg" aria-hidden="true">call</span>
                                    {{ __('home.emergency_standard') }}
                                </span>
                                <a href="tel:71190100" class="num-ltr text-body-md font-black tabular-nums text-on-surface hover:text-primary transition-colors">{{ __('home.standard_number') }}</a>
                            </div>
                        </div>
                    </div>
                </aside>
            </div>
        </div>
    </section>

    <!-- ===========================================================
         LES 3 ÉTAPES — rassurer l'usager avant la liste des services
         =========================================================== -->
    <section class="py-12 sm:py-16 no-print" aria-label="{{ __('home.steps_title') }}">
        <div class="max-w-7xl mx-auto px-4 sm:px-6">
            <div class="text-center max-w-2xl mx-auto mb-10 sm:mb-12">
                <h2 class="text-headline-md sm:text-headline-lg text-on-surface tracking-tight mb-3">{{ __('home.steps_title') }}</h2>
                <p class="text-body-md text-secondary">{{ __('home.steps_subtitle') }}</p>
            </div>

            <ol class="grid sm:grid-cols-3 gap-4 sm:gap-6 list-none">
                <li class="relative flex items-start gap-4 rounded-lg border border-surface-dim bg-surface-container-lowest p-5 shadow-[0_1px_2px_rgba(19,27,46,0.05)]">
                    <span class="w-10 h-10 shrink-0 rounded-full bg-primary/10 text-primary inline-flex items-center justify-center font-black text-lg" aria-hidden="true">1</span>
                    <div>
                        <h3 class="text-headline-sm text-on-surface mb-1">{{ __('home.step1_title') }}</h3>
                        <p class="text-body-sm text-secondary leading-relaxed">{{ __('home.step1_desc') }}</p>
                    </div>
                </li>
                <li class="relative flex items-start gap-4 rounded-lg border border-surface-dim bg-surface-container-lowest p-5 shadow-[0_1px_2px_rgba(19,27,46,0.05)]">
                    <span class="w-10 h-10 shrink-0 rounded-full bg-primary/10 text-primary inline-flex items-center justify-center font-black text-lg" aria-hidden="true">2</span>
                    <div>
                        <h3 class="text-headline-sm text-on-surface mb-1">{{ __('home.step2_title') }}</h3>
                        <p class="text-body-sm text-secondary leading-relaxed">{{ __('home.step2_desc') }}</p>
                    </div>
                </li>
                <li class="relative flex items-start gap-4 rounded-lg border border-surface-dim bg-surface-container-lowest p-5 shadow-[0_1px_2px_rgba(19,27,46,0.05)]">
                    <span class="w-10 h-10 shrink-0 rounded-full bg-primary/10 text-primary inline-flex items-center justify-center font-black text-lg" aria-hidden="true">3</span>
                    <div>
                        <h3 class="text-headline-sm text-on-surface mb-1">{{ __('home.step3_title') }}</h3>
                        <p class="text-body-sm text-secondary leading-relaxed">{{ __('home.step3_desc') }}</p>
                    </div>
                </li>
            </ol>
        </div>
    </section>

    <!-- ===========================================================
         SERVICES — grille redessinée + accès au catalogue complet
         =========================================================== -->
    <x-services-showcase :showViewAll="true" />

    <!-- ===========================================================
         STATISTIQUES — chiffres sobres, accent rouge discret
         =========================================================== -->
    <section class="py-10 sm:py-12 border-y border-surface-dim bg-surface-container-low" aria-label="{{ __('stats.services') }}">
        <div class="max-w-7xl mx-auto px-4 sm:px-6">
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-6 sm:gap-8">
                <div class="text-center">
                    <p class="text-3xl sm:text-4xl font-black tabular-nums text-on-surface mb-2">12+</p>
                    <div class="h-1 w-8 bg-primary/70 rounded-full mx-auto mb-2.5" aria-hidden="true"></div>
                    <p class="text-[11px] font-bold uppercase tracking-wider text-secondary">{{ __('stats.services') }}</p>
                </div>
                <div class="text-center">
                    <p class="text-3xl sm:text-4xl font-black tabular-nums text-on-surface mb-2">{{ \App\Models\User::count() }}+</p>
                    <div class="h-1 w-8 bg-primary/70 rounded-full mx-auto mb-2.5" aria-hidden="true"></div>
                    <p class="text-[11px] font-bold uppercase tracking-wider text-secondary">{{ __('stats.users') }}</p>
                </div>
                <div class="text-center">
                    <p class="text-3xl sm:text-4xl font-black tabular-nums text-on-surface mb-2">1 247</p>
                    <div class="h-1 w-8 bg-primary/70 rounded-full mx-auto mb-2.5" aria-hidden="true"></div>
                    <p class="text-[11px] font-bold uppercase tracking-wider text-secondary">{{ __('stats.completed') }}</p>
                </div>
                <div class="text-center">
                    <p class="text-3xl sm:text-4xl font-black tabular-nums text-on-surface mb-2">96%</p>
                    <div class="h-1 w-8 bg-primary/70 rounded-full mx-auto mb-2.5" aria-hidden="true"></div>
                    <p class="text-[11px] font-bold uppercase tracking-wider text-secondary">{{ __('stats.satisfaction') }}</p>
                </div>
            </div>
        </div>
    </section>

    <!-- ===========================================================
         BANDE D'ACTION FINALE — bleu nuit institutionnel (pas de rouge)
         =========================================================== -->
    <section class="cta-band relative overflow-hidden no-print">
        <div class="relative max-w-4xl mx-auto px-4 sm:px-6 py-12 sm:py-16 text-center">
            <h2 class="text-headline-md sm:text-headline-lg text-inverse-on-surface tracking-tight mb-4">
                {{ __('home.cta_title') }}
            </h2>
            <p class="text-body-lg text-inverse-on-surface/80 mb-8 max-w-2xl mx-auto leading-relaxed">
                {{ __('home.cta_text') }}
            </p>
            <div class="flex flex-col sm:flex-row items-center justify-center gap-3 sm:gap-4">
                @auth
                    @if ($hasRequests)
                        <a href="{{ route('mes-demandes') }}" class="ui-btn-primary w-full sm:w-auto px-8 py-3.5 text-body-md">
                            {{ __('nav.my_requests') }}
                        </a>
                    @endif
                    <a href="#services" class="inline-flex w-full sm:w-auto items-center justify-center px-8 py-3.5 rounded border border-inverse-on-surface/25 text-inverse-on-surface font-bold hover:bg-inverse-on-surface/10 transition-colors">
                        {{ __('nav.services') }}
                    </a>
                @else
                    <a href="{{ route('register') }}" class="ui-btn-primary w-full sm:w-auto px-8 py-3.5 text-body-md">
                        {{ __('register.submit') }}
                    </a>
                    <a href="{{ route('login') }}" class="inline-flex w-full sm:w-auto items-center justify-center px-8 py-3.5 rounded border border-inverse-on-surface/25 text-inverse-on-surface font-bold hover:bg-inverse-on-surface/10 transition-colors">
                        {{ __('login.title') }}
                    </a>
                @endauth
            </div>
        </div>
    </section>
</x-app-layout>
