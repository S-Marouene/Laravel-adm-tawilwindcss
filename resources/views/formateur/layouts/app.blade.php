<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#1E40AF">

        @php
            $favicon = setting('app_favicon') ? Storage::url(setting('app_favicon')) . '?v=' . date('Ymd') : '/favicon.ico';
        @endphp
        <link rel="icon" type="image/x-icon" href="{{ $favicon }}">
        <title>@yield('title', __('training.formateur_portal')) - {{ setting('app_name', __('app.name')) }}</title>

        @vite(['resources/css/app.css', 'resources/js/app.js'])

        <script>
            (function () {
                if (localStorage.getItem('theme') === 'dark') {
                    document.documentElement.classList.add('dark');
                }
            })();
        </script>
        @stack('styles')
    </head>
    <body class="font-sans antialiased bg-surface-container-low dark:bg-surface-dim text-on-surface">
        <x-app-alerts />

        <header class="sticky top-0 z-30 border-b border-surface-dim bg-surface-container-lowest/95 backdrop-blur dark:border-gray-700 dark:bg-gray-900/95">
            <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-6">
                <a href="{{ route('formateur.index') }}" class="flex items-center gap-2.5">
                    <img src="/images/logo.png" alt="" class="h-9 w-9 object-contain">
                    <span class="leading-tight">
                        <span class="block text-[10px] font-bold uppercase tracking-widest text-secondary">{{ setting('app_name', __('app.name')) }}</span>
                        <span class="block text-sm font-extrabold text-primary dark:text-blue-300">{{ __('training.formateur_portal') }}</span>
                    </span>
                </a>

                <div class="flex items-center gap-3">
                    <div class="text-end">
                        <p class="text-xs font-bold text-on-surface dark:text-gray-100">{{ auth()->user()?->name }}</p>
                        <p class="text-[10px] text-secondary" dir="ltr">{{ auth()->user()?->email }}</p>
                    </div>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="inline-flex items-center gap-1 rounded-xl border border-surface-dim px-3 py-2 text-xs font-semibold text-secondary hover:bg-surface-container dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-800">
                            <span class="material-symbols-outlined text-base" aria-hidden="true">logout</span>
                            <span class="hidden sm:inline">{{ __('training.formateur_logout') }}</span>
                        </button>
                    </form>
                </div>
            </div>
        </header>

        <main class="mx-auto max-w-5xl px-4 py-6 sm:px-6 sm:py-8">
            @if ($errors->any())
                <div class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900/50 dark:bg-red-900/15 dark:text-red-300">
                    <div class="flex items-start gap-2">
                        <span class="material-symbols-outlined text-base" aria-hidden="true">error</span>
                        <div>
                            <p class="font-bold">{{ __('training.formateur_save_error') }}</p>
                            <ul class="mt-1 list-inside list-disc space-y-0.5 text-xs">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                </div>
            @endif

            @yield('content')
        </main>

        @stack('scripts')
    </body>
</html>
