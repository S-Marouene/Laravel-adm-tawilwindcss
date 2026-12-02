import Alpine from 'alpinejs';
import Swal from 'sweetalert2';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import flatpickr from 'flatpickr';
import { French } from 'flatpickr/dist/l10n/fr.js';
import { Arabic } from 'flatpickr/dist/l10n/ar.js';
import 'sweetalert2/dist/sweetalert2.min.css';
import 'boxicons/css/boxicons.min.css';

window.Swal = Swal;
window.Alpine = Alpine;

// ------------------------------------------------------------------
// Laravel Echo — real-time via Reverb (Pusher-compatible protocol)
// Initialised here once; Alpine components subscribe to channels
// after DOM boot. Only active for authenticated users (the meta tag
// is rendered by the layouts only when auth()->check()).
// ------------------------------------------------------------------
window.Pusher = Pusher;

if (document.querySelector('meta[name="reverb-key"]')) {
    window.Echo = new Echo({
        broadcaster:       'reverb',
        key:               document.querySelector('meta[name="reverb-key"]').content,
        wsHost:            document.querySelector('meta[name="reverb-host"]').content,
        wsPort:            parseInt(document.querySelector('meta[name="reverb-port"]').content) || 8080,
        wssPort:           parseInt(document.querySelector('meta[name="reverb-port"]').content) || 443,
        forceTLS:          (document.querySelector('meta[name="reverb-scheme"]')?.content ?? 'http') === 'https',
        enabledTransports: ['ws', 'wss'],
        authEndpoint:      '/broadcasting/auth',
    });
}

/**
 * Locale Switcher Component
 * - Switches locale instantly (client-side)
 * - Updates dir attribute on <html>
 * - Stores preference in localStorage + cookies
 * - Smooth transition overlay on switch
 */
Alpine.data('localeSwitcher', () => ({
    open: false,
    currentLocale: document.documentElement.getAttribute('lang')?.substring(0, 2) || 'fr',
    switching: false,

    init() {
        // Restore from localStorage on mount (before any server response)
        const stored = localStorage.getItem('user_locale');
        if (stored && ['fr', 'ar'].includes(stored) && stored !== this.currentLocale) {
            this.applyLocale(stored, false);
        }

        // Listen for Escape key
        this.$watch('open', (value) => {
            if (value) {
                this.$nextTick(() => {
                    this.$el.querySelector('button').focus();
                });
            }
        });
    },

    switchLocale(locale) {
        if (this.switching || locale === this.currentLocale) {
            this.open = false;
            return;
        }

        this.open = false;
        this.switching = true;

        // Show transition overlay
        this.showTransitionOverlay();

        // 1. Update the page immediately (optimistic)
        this.currentLocale = locale;
        const dir = locale === 'ar' ? 'rtl' : 'ltr';
        document.documentElement.setAttribute('lang', locale === 'ar' ? 'ar' : 'fr');
        document.documentElement.setAttribute('dir', dir);
        localStorage.setItem('user_locale', locale);

        // 2. Persist to server (async) then reload once complete
        const serverSync = fetch(`/locale/${locale}`, {
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        }).catch(() => {
            // Silent fail – cookie + localStorage handle it
        });

        // 3. Set client-side cookie (not encrypted, excluded from EncryptCookies)
        document.cookie = `user_locale=${locale}; path=/; max-age=${60*60*24*365}; SameSite=Lax`;

        // 4. Wait for server sync (up to 3s) then reload
        Promise.race([
            serverSync,
            new Promise(resolve => setTimeout(resolve, 3000))
        ]).finally(() => {
            // Remove transition overlay
            const overlay = document.getElementById('locale-transition');
            if (overlay) overlay.remove();
            window.location.reload();
        });
    },

    applyLocale(locale, withReload = true) {
        // Used for init() restore — no reload needed
        this.currentLocale = locale;
        const dir = locale === 'ar' ? 'rtl' : 'ltr';

        document.documentElement.setAttribute('lang', locale === 'ar' ? 'ar' : 'fr');
        document.documentElement.setAttribute('dir', dir);
        localStorage.setItem('user_locale', locale);
        document.cookie = `user_locale=${locale}; path=/; max-age=${60*60*24*365}; SameSite=Lax`;
    },

    showTransitionOverlay() {
        // Remove any existing overlay first
        const existing = document.getElementById('locale-transition');
        if (existing) existing.remove();

        // Create a brief overlay for smooth transition feel
        const overlay = document.createElement('div');
        overlay.id = 'locale-transition';
        overlay.style.cssText = `
            position: fixed;
            inset: 0;
            z-index: 9999;
            background: #0F172A;
            opacity: 0;
            pointer-events: none;
            transition: opacity 0.25s ease-out;
        `;
        document.body.appendChild(overlay);

        // Trigger fade-in after paint
        requestAnimationFrame(() => {
            overlay.style.opacity = '1';
        });
    },

}));

// Mobile Menu Component
Alpine.data('mobileMenu', () => ({
    open: false
}));

// Stats Counter Animation
Alpine.data('statsCounter', (target) => ({
    count: 0,
    init() {
        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    this.animateCount(target);
                    observer.unobserve(entry.target);
                }
            });
        }, { threshold: 0.5 });
        observer.observe(this.$el);
    },
    animateCount(target) {
        let start = 0;
        const duration = 2000;
        const step = timestamp => {
            if (!start) start = timestamp;
            const progress = Math.min((timestamp - start) / duration, 1);
            this.count = Math.floor(progress * target);
            if (progress < 1) {
                requestAnimationFrame(step);
            }
        };
        requestAnimationFrame(step);
    }
}));

// Smooth scroll for anchor links
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function (e) {
            const href = this.getAttribute('href');
            if (href === '#') return;
            e.preventDefault();
            const target = document.querySelector(href);
            if (target) {
                target.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        });
    });
});

/**
 * Theme Toggle Component
 * - Toggles dark class on <html>
 * - Persists preference in localStorage
 * - Default is light mode
 */
Alpine.data('themeToggle', () => ({
    isDark: localStorage.getItem('theme') === 'dark',

    init() {
        const stored = localStorage.getItem('theme');
        if (stored === 'dark') {
            document.documentElement.classList.add('dark');
            this.isDark = true;
        } else {
            document.documentElement.classList.remove('dark');
            this.isDark = false;
        }
    },

    toggle() {
        this.isDark = !this.isDark;
        if (this.isDark) {
            document.documentElement.classList.add('dark');
            localStorage.setItem('theme', 'dark');
        } else {
            document.documentElement.classList.remove('dark');
            localStorage.setItem('theme', 'light');
        }
    },
}));

/**
 * Fullscreen Toggle Component
 */
Alpine.data('fullscreenToggle', () => ({
    isFullscreen: false,

    toggle() {
        if (!document.fullscreenElement && !document.webkitFullscreenElement) {
            this.openFullscreen();
        } else {
            this.closeFullscreen();
        }
    },

    openFullscreen() {
        const el = document.documentElement;
        if (el.requestFullscreen) {
            el.requestFullscreen();
        } else if (el.webkitRequestFullscreen) {
            el.webkitRequestFullscreen();
        }
        this.isFullscreen = true;
    },

    closeFullscreen() {
        if (document.exitFullscreen) {
            document.exitFullscreen();
        } else if (document.webkitExitFullscreen) {
            document.webkitExitFullscreen();
        }
        this.isFullscreen = false;
    },

    init() {
        document.addEventListener('fullscreenchange', () => {
            this.isFullscreen = !!document.fullscreenElement;
        });
        document.addEventListener('webkitfullscreenchange', () => {
            this.isFullscreen = !!document.webkitFullscreenElement;
        });
    }
}));

/**
 * Search Modal Component
 */
Alpine.data('searchModal', () => ({
    open: false,
    query: '',
    results: [],
    recentSearches: ['Dashboard', 'Users', 'Roles', 'Settings'],

    init() {
        this.$watch('open', (val) => {
            if (val) {
                this.$nextTick(() => {
                    this.$el.querySelector('input').focus();
                });
            }
        });

        // Listen for keyboard shortcut (Ctrl+K / Cmd+K)
        document.addEventListener('keydown', (e) => {
            if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
                e.preventDefault();
                this.open = !this.open;
            }
            if (e.key === 'Escape') {
                this.open = false;
            }
        });
    },

    search() {
        if (!this.query.trim()) {
            this.results = [];
            return;
        }
        // Simple client-side search suggestions
        const pages = [
            { title: 'Dashboard', url: '/admin', icon: 'bx bx-home' },
            { title: 'Users', url: '/admin/users', icon: 'bx bx-user' },
            { title: 'Roles', url: '/admin/roles', icon: 'bx bx-shield' },
            { title: 'Permissions', url: '/admin/permissions', icon: 'bx bx-lock' },
            { title: 'Activity Logs', url: '/admin/activity-logs', icon: 'bx bx-history' },
            { title: 'Settings', url: '/admin/settings', icon: 'bx bx-cog' },
            { title: 'Stepper', url: '/admin/advanced-ui/stepper', icon: 'bx bx-sort' },
            { title: 'Modals', url: '/admin/advanced-ui/modals', icon: 'bx bx-window' },
            { title: 'Accordions', url: '/admin/advanced-ui/accordions', icon: 'bx bx-chevron-down' },
            { title: 'Tabs', url: '/admin/advanced-ui/tabs', icon: 'bx bx-tab' },
            { title: 'Carousel', url: '/admin/advanced-ui/carousel', icon: 'bx bx-slideshow' },
            { title: 'Tooltips', url: '/admin/advanced-ui/tooltips', icon: 'bx bx-info-circle' },
            { title: 'Dropdowns', url: '/admin/advanced-ui/dropdowns', icon: 'bx bx-chevron-down' },
            { title: 'Sweet Alerts', url: '/admin/advanced-ui/sweet-alerts', icon: 'bx bx-bell' },
        ];
        const q = this.query.toLowerCase();
        this.results = pages.filter(p =>
            p.title.toLowerCase().includes(q)
        );
    }
}));

/**
 * Notification Panel — real-time bell panel for both admin and citizen layouts.
 *
 * - Loads existing notifications from the API on mount
 * - Subscribes to the user's private Echo channel for instant pushes
 * - Supports: mark-one-read, mark-all-read, delete-one, delete-all
 * - Shows an in-page toast (SweetAlert2 toast) for each new push
 *
 * Expects a meta tag `<meta name="auth-user-id" content="{{ auth()->id() }}">` to exist.
 */
Alpine.data('notificationPanel', () => ({
    open:         false,
    notifications: [],
    unreadCount:  0,
    loading:      true,

    // ── Bootstrap ─────────────────────────────────────────────────────
    init() {
        // Read server-rendered unread count so the badge shows instantly
        const countMeta = document.querySelector('meta[name="unread-notifications"]');
        if (countMeta) {
            this.unreadCount = parseInt(countMeta.content) || 0;
        }
        this.fetchNotifications();
        this.subscribeEcho();

        // Close on Escape
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') this.open = false;
        });
    },

    // ── Fetch from API ────────────────────────────────────────────────
    async fetchNotifications() {
        this.loading = true;
        try {
            const res = await fetch('/notifications', {
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                },
                credentials: 'same-origin',
            });
            if (!res.ok) return;
            const data = await res.json();
            this.notifications = data.notifications ?? [];
            this.unreadCount   = data.unread_count ?? 0;
        } catch (e) {
            // silent — offline or not logged in
        } finally {
            this.loading = false;
        }
    },

    // ── Real-time subscription ────────────────────────────────────────
    subscribeEcho() {
        const userIdMeta = document.querySelector('meta[name="auth-user-id"]');
        if (!userIdMeta || !window.Echo) return;

        const userId = userIdMeta.content;

        window.Echo
            .private(`user.${userId}`)
            .notification((payload) => {
                // Determine the user's active locale from the html[lang] attribute
                const locale = document.documentElement.getAttribute('lang')?.startsWith('ar') ? 'ar' : 'fr';

                const notif = {
                    id:      payload.id ?? ('live_' + Date.now()),
                    level:   payload.level   ?? payload.data?.level   ?? 'info',
                    title:   (locale === 'ar'
                                ? (payload.title_ar ?? payload.data?.title_ar)
                                : (payload.title_fr ?? payload.data?.title_fr))
                             ?? payload.title ?? payload.data?.title ?? 'Notification',
                    body:    (locale === 'ar'
                                ? (payload.body_ar  ?? payload.data?.body_ar)
                                : (payload.body_fr  ?? payload.data?.body_fr))
                             ?? payload.body  ?? payload.data?.body  ?? '',
                    url:     payload.url     ?? payload.data?.url     ?? null,
                    read_at: null,
                    at:      locale === 'ar' ? 'الآن' : 'à l\'instant',
                };

                // Prepend to the list
                this.notifications.unshift(notif);
                this.unreadCount++;

                // Pop-up toast
                this.showToast(notif);
            });
    },

    // ── Toast popup ───────────────────────────────────────────────────
    showToast(notif) {
        const iconMap = { success: 'success', danger: 'error', warning: 'warning', info: 'info' };
        const icon    = iconMap[notif.level] ?? 'info';

        Swal.fire({
            toast:             true,
            position:          document.documentElement.dir === 'rtl' ? 'bottom-start' : 'bottom-end',
            icon:              icon,
            title:             notif.title,
            text:              notif.body,
            showConfirmButton: false,
            timer:             5000,
            timerProgressBar:  true,
            showCloseButton:   true,
            customClass: {
                popup:           'swal2-toast-popup swal2-notif-toast',
                icon:             'swal2-toast-icon',
                title:            'swal2-toast-title',
                htmlContainer:    'swal2-toast-body',
                timerProgressBar: 'swal2-toast-progress',
                closeButton:      'swal2-toast-close',
            },
            didOpen: (toast) => {
                toast.onmouseenter = Swal.stopTimer;
                toast.onmouseleave = Swal.resumeTimer;
                toast.addEventListener('click', () => {
                    if (notif.url) window.location.href = notif.url;
                });
            },
        });
    },

    // ── Mark one read ─────────────────────────────────────────────────
    async markRead(notif) {
        if (notif.read_at) return;
        notif.read_at = new Date().toISOString();
        this.unreadCount = Math.max(0, this.unreadCount - 1);

        // Skip API call for live (not yet persisted) notifications
        if (String(notif.id).startsWith('live_')) return;

        await fetch(`/notifications/${notif.id}/read`, {
            method:  'PATCH',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                'Accept':       'application/json',
            },
            credentials: 'same-origin',
        }).catch(() => {});
    },

    // ── Mark all read ─────────────────────────────────────────────────
    async markAllRead() {
        this.notifications.forEach(n => { n.read_at = n.read_at ?? new Date().toISOString(); });
        this.unreadCount = 0;

        await fetch('/notifications/mark-all-read', {
            method:  'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                'Accept':       'application/json',
            },
            credentials: 'same-origin',
        }).catch(() => {});
    },

    // ── Delete one ────────────────────────────────────────────────────
    async removeNotification(notif) {
        const idx = this.notifications.indexOf(notif);
        if (idx === -1) return;
        if (!notif.read_at) this.unreadCount = Math.max(0, this.unreadCount - 1);
        this.notifications.splice(idx, 1);

        if (String(notif.id).startsWith('live_')) return;

        await fetch(`/notifications/${notif.id}`, {
            method:  'DELETE',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                'Accept':       'application/json',
            },
            credentials: 'same-origin',
        }).catch(() => {});
    },

    // ── Delete all ────────────────────────────────────────────────────
    async clearAll() {
        this.notifications = [];
        this.unreadCount   = 0;

        await fetch('/notifications', {
            method:  'DELETE',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                'Accept':       'application/json',
            },
            credentials: 'same-origin',
        }).catch(() => {});
    },

    // ── Navigate and mark read ────────────────────────────────────────
    async navigateTo(notif) {
        await this.markRead(notif);
        if (notif.url) window.location.href = notif.url;
    },
}));

/**
 * Sidebar Manager Component
 * Manages the desktop sidebar collapsed/expanded state
 * Persists preference in localStorage
 */
Alpine.data('sidebarManager', () => ({
    collapsed: localStorage.getItem('sidebar_collapsed') === 'true',
    mobileOpen: false,

    get sidebarWidth() {
        return this.collapsed ? 'w-16' : 'w-60';
    },

    toggle() {
        this.collapsed = !this.collapsed;
        localStorage.setItem('sidebar_collapsed', this.collapsed);
    },

    toggleMobile() {
        this.mobileOpen = !this.mobileOpen;
    },

    closeMobile() {
        this.mobileOpen = false;
    }
}));

// ==============================
// ADVANCED UI DEMO COMPONENTS
// ==============================

// ==============================
// STEPPER COMPONENTS
// ==============================

/**
 * Basic Stepper - Linear step-by-step wizard
 */
Alpine.data('basicStepper', () => ({
    current: 0,
    steps: ['Name & Email', 'Contact', 'Payment'],
    get isFirst() { return this.current === 0; },
    get isLast() { return this.current === this.steps.length - 1; },
    next() { if (!this.isLast) this.current++; },
    prev() { if (!this.isFirst) this.current--; },
    goTo(i) { this.current = i; },
    reset() { this.current = 0; },
    finish() { this.current = this.steps.length; },
    isActive(i) { return this.current === i; },
    isCompleted(i) { return this.current > i; },
    isDisabled(i) { return i > this.current + 1; }
}));

/**
 * Non-Linear Stepper - Can jump to any step
 */
Alpine.data('nonLinearStepper', () => ({
    current: 0,
    completed: [],
    steps: ['Name & Email', 'Contact', 'Payment'],
    get isFirst() { return this.current === 0; },
    get isLast() { return this.current === this.steps.length - 1; },
    next() { if (!this.isLast) { if (!this.completed.includes(this.current)) this.completed.push(this.current); this.current++; } },
    prev() { if (!this.isFirst) this.current--; },
    goTo(i) { this.current = i; },
    reset() { this.current = 0; this.completed = []; },
    finish() { if (!this.completed.includes(this.current)) this.completed.push(this.current); this.current = this.steps.length; },
    isActive(i) { return this.current === i; },
    isCompleted(i) { return this.completed.includes(i); },
    completeStep(i) { if (!this.completed.includes(i)) this.completed.push(i); }
}));

/**
 * Skipped Stepper - Steps can be skipped
 */
Alpine.data('skippedStepper', () => ({
    current: 0,
    skipped: [],
    completed: [],
    steps: ['Name & Email', 'Contact', 'Payment'],
    get isFirst() { return this.current === 0; },
    get isLast() { return this.current === this.steps.length - 1; },
    next() { if (!this.completed.includes(this.current)) this.completed.push(this.current); if (!this.isLast) this.current++; },
    prev() { if (!this.isFirst) this.current--; },
    goTo(i) { this.current = i; },
    reset() { this.current = 0; this.skipped = []; this.completed = []; },
    finish() { if (!this.completed.includes(this.current)) this.completed.push(this.current); this.current = this.steps.length; },
    skip() { this.skipped.push(this.current); if (!this.isLast) this.current++; },
    isActive(i) { return this.current === i; },
    isCompleted(i) { return this.completed.includes(i); },
    isSkipped(i) { return this.skipped.includes(i); }
}));

/**
 * Active Stepper - Pre-set to step 2
 */
Alpine.data('activeStepper', () => ({
    current: 1,
    completed: [0],
    steps: ['Name & Email', 'Contact', 'Payment'],
    get isFirst() { return this.current === 0; },
    get isLast() { return this.current === this.steps.length - 1; },
    next() { if (!this.completed.includes(this.current)) this.completed.push(this.current); if (!this.isLast) this.current++; },
    prev() { if (!this.isFirst) this.current--; },
    goTo(i) { this.current = i; },
    reset() { this.current = 0; this.completed = []; },
    finish() { if (!this.completed.includes(this.current)) this.completed.push(this.current); this.current = this.steps.length; },
    isActive(i) { return this.current === i; },
    isCompleted(i) { return this.completed.includes(i); }
}));

/**
 * Vertical Stepper - Vertical layout with connecting lines
 */
Alpine.data('verticalStepper', () => ({
    current: 0,
    completed: [],
    steps: ['Application', 'Review', 'Approval', 'Completion'],
    get isFirst() { return this.current === 0; },
    get isLast() { return this.current === this.steps.length - 1; },
    next() { if (!this.completed.includes(this.current)) this.completed.push(this.current); if (!this.isLast) this.current++; },
    prev() { if (!this.isFirst) this.current--; },
    goTo(i) { this.current = i; },
    reset() { this.current = 0; this.completed = []; },
    finish() { if (!this.completed.includes(this.current)) this.completed.push(this.current); this.current = this.steps.length; },
    isActive(i) { return this.current === i; },
    isCompleted(i) { return this.completed.includes(i); }
}));

/**
 * Icon Stepper - Steps with SVG icons
 */
Alpine.data('iconStepper', () => ({
    current: 0,
    completed: [],
    steps: [
        { label: 'Account', icon: 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z' },
        { label: 'Security', icon: 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z' },
        { label: 'Payment', icon: 'M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z' },
        { label: 'Done', icon: 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z' },
    ],
    get isFirst() { return this.current === 0; },
    get isLast() { return this.current === this.steps.length - 1; },
    next() { if (!this.completed.includes(this.current)) this.completed.push(this.current); if (!this.isLast) this.current++; },
    prev() { if (!this.isFirst) this.current--; },
    goTo(i) { this.current = i; },
    reset() { this.current = 0; this.completed = []; },
    finish() { if (!this.completed.includes(this.current)) this.completed.push(this.current); this.current = this.steps.length; },
    isActive(i) { return this.current === i; },
    isCompleted(i) { return this.completed.includes(i); }
}));

/**
 * Pill Stepper - Pill/tab style step navigation
 */
Alpine.data('pillStepper', () => ({
    current: 0,
    completed: [],
    steps: ['Cart', 'Checkout', 'Payment', 'Confirmation'],
    get isFirst() { return this.current === 0; },
    get isLast() { return this.current === this.steps.length - 1; },
    next() { if (!this.completed.includes(this.current)) this.completed.push(this.current); if (!this.isLast) this.current++; },
    prev() { if (!this.isFirst) this.current--; },
    goTo(i) { this.current = i; },
    reset() { this.current = 0; this.completed = []; },
    finish() { if (!this.completed.includes(this.current)) this.completed.push(this.current); this.current = this.steps.length; },
    isActive(i) { return this.current === i; },
    isCompleted(i) { return this.completed.includes(i); }
}));

/**
 * Modal Manager (admin/advanced-ui/modals)
 * Manages multiple modal dialogs (info, confirm, form, fullscreen)
 */
Alpine.data('modalManager', () => ({
    modalOpen: false,
    modalType: null,
    openModal(type) {
        this.modalType = type;
        this.modalOpen = true;
        document.body.style.overflow = 'hidden';
    },
    closeModal() {
        this.modalOpen = false;
        document.body.style.overflow = '';
        setTimeout(() => { this.modalType = null; }, 200);
    }
}));

/**
 * Accordion Demo (admin/advanced-ui/accordions)
 * Single-open, multi-open, and nested accordion examples
 */
Alpine.data('accordionDemo', () => ({
    // Single-open accordion state
    active: null,
    // Multi-open accordion state
    open: [],
    // Nested accordion state
    section: null,
    subsection: null,

    faqs: [
        { q: 'What is an accordion component?', a: 'An accordion is a vertically stacked set of interactive headings that each contain a title, content snippet, or thumbnail representing a section of content. The headings function as controls that enable users to reveal or hide their associated sections of content.' },
        { q: 'When should I use accordions?', a: 'Accordions are ideal for FAQs, step-by-step guides, mobile navigation menus, and any scenario where you need to present a large amount of content in a compact, organized manner without overwhelming the user.' },
        { q: 'Can I open multiple accordions at once?', a: 'Yes! The multi-open variant allows users to expand multiple sections simultaneously. This is useful for comparison scenarios or when users need to reference content from different sections at the same time.' },
        { q: 'Are accordions accessible?', a: 'Properly implemented accordions follow WAI-ARIA design patterns. They should use appropriate ARIA attributes including aria-expanded, aria-controls, and role="region" to ensure screen readers can navigate them effectively.' },
    ],
    items: [
        { title: 'Getting Started', desc: 'Begin by installing the package via npm or yarn. Once installed, import the component into your project and register it with Alpine.js. The setup process takes less than five minutes.' },
        { title: 'Configuration', desc: 'Customize the behavior by setting options like animation duration, auto-collapse behavior, and default open states. All options are fully documented with examples.' },
        { title: 'Theming', desc: 'Apply your own styles using CSS custom properties or Tailwind CSS classes. The component supports both light and dark themes out of the box with zero additional configuration.' },
        { title: 'API Reference', desc: 'The component exposes a comprehensive API including programmatic open/close methods, event callbacks for state changes, and lifecycle hooks for custom integrations.' },
    ],
    nested: [
        {
            name: 'UI Components',
            gradient: 'from-gov-500 to-gov-700',
            children: [
                { name: 'Buttons', content: 'Button components include primary, secondary, ghost, and danger variants. Each supports loading states, icon positioning, and multiple sizes from xs to xl.' },
                { name: 'Forms', content: 'Form components cover inputs, selects, checkboxes, radios, and textareas. All come with validation states, labels, and error message handling.' },
            ]
        },
        {
            name: 'Data Display',
            gradient: 'from-emerald-500 to-emerald-700',
            children: [
                { name: 'Tables', content: 'Data tables feature sorting, filtering, pagination, and row selection. They are fully responsive and support sticky headers for long datasets.' },
                { name: 'Charts', content: 'Chart components visualize data with bar, line, pie, and area charts. They animate on render and support interactive tooltips and legends.' },
            ]
        },
        {
            name: 'Feedback',
            gradient: 'from-amber-500 to-amber-700',
            children: [
                { name: 'Alerts', content: 'Alert banners display success, warning, error, and info messages. They can be dismissed, auto-hide after a configurable duration, and stack vertically.' },
                { name: 'Skeleton', content: 'Skeleton loaders provide placeholder content while data is being fetched. Multiple shapes and sizes are available for different layout patterns.' },
            ]
        },
    ]
}));

/**
 * Basic Carousel (admin/advanced-ui/carousel)
 * Full-width sliding carousel with autoplay
 */
Alpine.data('basicCarousel', () => ({
    current: 0,
    autoplay: true,
    interval: null,
    slides: [
        { title: 'Welcome to Advanced UI', subtitle: 'Explore beautiful, interactive components built with Alpine.js', color1: '#1E40AF', color2: '#3730A3' },
        { title: 'Fully Responsive', subtitle: 'All components adapt seamlessly to any screen size', color1: '#0D9488', color2: '#0F766E' },
        { title: 'Dark Mode Ready', subtitle: 'Built-in dark mode support for every component', color1: '#6D28D9', color2: '#4C1D95' },
        { title: 'Easy to Customize', subtitle: 'Tailwind CSS makes styling simple and flexible', color1: '#DC2626', color2: '#991B1B' },
    ],
    startAutoplay() { this.interval = setInterval(() => { this.next(); }, 4000); },
    stopAutoplay() { clearInterval(this.interval); this.interval = null; },
    next() { this.current = (this.current + 1) % this.slides.length; },
    prev() { this.current = (this.current - 1 + this.slides.length) % this.slides.length; },
    goTo(i) { this.current = i; },
    init() { if (this.autoplay) this.startAutoplay(); },
    destroy() { this.stopAutoplay(); }
}));

/**
 * Card Carousel (admin/advanced-ui/carousel)
 * Horizontal scrollable card carousel
 */
Alpine.data('cardCarousel', () => ({
    cards: [
        { title: 'Analytics Dashboard', desc: 'Real-time metrics and insights for your business performance and growth tracking.', icon: 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z', bg: '#EEF2FF', color: '#4F46E5' },
        { title: 'User Management', desc: 'Efficiently manage users, roles, and permissions with an intuitive interface.', icon: 'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z', bg: '#F0FDF4', color: '#16A34A' },
        { title: 'Email Templates', desc: 'Beautiful, responsive email templates for all your transactional and marketing needs.', icon: 'M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z', bg: '#FEF3C7', color: '#D97706' },
        { title: 'File Manager', desc: 'Organize, upload, and share files with a powerful cloud-based file management system.', icon: 'M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z', bg: '#F3E8FF', color: '#9333EA' },
        { title: 'Calendar', desc: 'Stay organized with a feature-rich calendar supporting events, reminders, and sharing.', icon: 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z', bg: '#FCE7F3', color: '#DB2777' },
        { title: 'Inbox & Chat', desc: 'Real-time messaging system with threads, attachments, and read receipts.', icon: 'M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z', bg: '#E0F2FE', color: '#0284C7' },
    ],
    scroll(dir) {
        const container = this.$refs.container;
        const scrollAmount = container.querySelector('.snap-start').offsetWidth + 16;
        container.scrollBy({ left: dir * scrollAmount, behavior: 'smooth' });
    }
}));

/**
 * Testimonial Carousel (admin/advanced-ui/carousel)
 * Auto-rotating testimonial slider
 */
Alpine.data('testimonialCarousel', () => ({
    current: 0,
    testimonials: [
        { initials: 'AK', name: 'Amira Khelifi', role: 'Product Manager', text: 'This admin panel has completely transformed how we manage our backend operations. The UI is incredibly intuitive and the components are well-crafted.' },
        { initials: 'MB', name: 'Mehdi Benali', role: 'Lead Developer', text: 'The quality of the codebase is outstanding. Every component is thoughtfully designed with accessibility and performance in mind.' },
        { initials: 'SL', name: 'Sofia Lahmar', role: 'UX Designer', text: 'I am impressed by the attention to detail in the design system. The dark mode implementation is flawless and the animations are buttery smooth.' },
        { initials: 'RA', name: 'Riadh Amrani', role: 'CTO', text: 'We evaluated several admin panels before choosing this one. The combination of Laravel and Alpine.js provides the perfect balance of power and simplicity.' },
    ],
    next() { this.current = (this.current + 1) % this.testimonials.length; },
    prev() { this.current = (this.current - 1 + this.testimonials.length) % this.testimonials.length; },
    init() { setInterval(() => { this.next(); }, 5000); }
}));

/**
 * Alert Manager (admin/advanced-ui/sweet-alerts)
 * Creates SweetAlert-style dialogs dynamically
 */
Alpine.data('alertManager', () => ({
    showAlert(type) {
        const alerts = {
            success: { title: 'Success!', message: 'Your operation has been completed successfully.', icon: '✅', color: 'emerald' },
            error: { title: 'Error!', message: 'Something went wrong. Please try again later.', icon: '❌', color: 'red' },
            warning: { title: 'Warning!', message: 'Please review before proceeding further.', icon: '⚠️', color: 'amber' },
            info: { title: 'Info!', message: 'Here is some useful information for you.', icon: 'ℹ️', color: 'sky' },
        };
        const alert = alerts[type];

        const overlay = document.createElement('div');
        overlay.className = 'fixed inset-0 z-50 flex items-center justify-center p-4';
        overlay.style.backgroundColor = 'rgba(0,0,0,0.5)';
        overlay.style.backdropFilter = 'blur(4px)';

        overlay.innerHTML = `
            <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl max-w-sm w-full p-6 text-center animate-fade-in" style="animation: alert-pop 0.3s cubic-bezier(0.16, 1, 0.3, 1) forwards;">
                <div class="text-5xl mb-4">${alert.icon}</div>
                <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-2">${alert.title}</h3>
                <p class="text-sm text-gray-500 dark:text-gray-400 mb-6">${alert.message}</p>
                <button onclick="this.closest('.fixed').remove()" class="px-6 py-2.5 rounded-lg text-sm font-semibold text-white bg-${alert.color}-600 hover:bg-${alert.color}-700 transition-all cursor-pointer">OK</button>
            </div>
        `;

        document.body.appendChild(overlay);
        overlay.addEventListener('click', (e) => { if (e.target === overlay) overlay.remove(); });
    }
}));

/**
 * Toast Manager (admin/advanced-ui/sweet-alerts)
 * Manages toast notification stack
 */
Alpine.data('toastManager', () => ({
    toasts: [],
    toastId: 0,

    init() {
        window.addEventListener('show-toast', (e) => {
            this.showToast(e.detail.type, e.detail.message);
        });
    },

    showToast(type, message) {
        const titles = { success: 'Success', error: 'Error', warning: 'Warning', info: 'Info' };
        const id = this.toastId++;
        this.toasts.push({ id, type, title: titles[type], message, show: true });
        setTimeout(() => { this.dismissToastById(id); }, 4000);
    },

    dismissToast(index) {
        this.toasts[index].show = false;
        setTimeout(() => { this.toasts.splice(index, 1); }, 300);
    },

    dismissToastById(id) {
        const index = this.toasts.findIndex(t => t.id === id);
        if (index !== -1) this.dismissToast(index);
    },

    showRandomToast() {
        const types = ['success', 'error', 'warning', 'info'];
        const messages = [
            'Operation completed successfully!',
            'Something went wrong. Please retry.',
            'This action requires your confirmation.',
            'New notification received.',
            'File uploaded successfully.',
            'Settings saved successfully.',
            'Connection restored.',
            'Update available v2.5.0',
        ];
        const type = types[Math.floor(Math.random() * types.length)];
        const msg = messages[Math.floor(Math.random() * messages.length)];
        this.showToast(type, msg);
    }
}));

/**
 * Confirm Manager (admin/advanced-ui/sweet-alerts)
 * Handles confirmation dialog state and cross-component toast communication
 */
Alpine.data('confirmManager', () => ({
    confirmDelete: false,
    confirmSubmit: false,
    confirmPrompt: false,
    showToast(type, message) {
        const toastEvent = new CustomEvent('show-toast', { detail: { type, message } });
        window.dispatchEvent(toastEvent);
    }
}));

/**
 * Bilingual Translator — Google-Translate-style ONE-WAY auto-translation
 * between the two note fields (Français <-> العربية).
 *
 *  - There is always exactly ONE driving language (`src`): the field the
 *    admin starts typing in, or the one picked with the swap button.
 *    Every keystroke in the source re-translates the counterpart after a
 *    short debounce — the target is freely rewritten, exactly how Google
 *    Translate updates its right-hand box on every edit.
 *  - Editing the TARGET is a free fix (it survives until the next source
 *    keystroke) but never flips the direction and never blocks the flow —
 *    the old "manual lock" that froze everything after a small tweak is
 *    gone by design.
 *  - The pause button (⏸) stops auto-translation entirely: both fields
 *    become plain manual textareas. Resume (▶) waits for the next
 *    keystroke to re-sync.
 *  - If the translation service is unreachable, the admin simply types
 *    the note by hand (nothing is blocked).
 */
Alpine.data('bilingualTranslator', () => ({
    url: '',         // proxy endpoint, read from data-translate-url in init()
    frText: '',
    arText: '',
    src: null,       // 'fr' | 'ar' — the driving language; null until first choice
    paused: false,   // auto-translation stopped by the admin (manual mode)
    busyFr: false,   // French side is being auto-filled (from Arabic)
    busyAr: false,   // Arabic side is being auto-filled (from French)
    frError: false,  // last auto-fill attempt failed (service unavailable)
    arError: false,
    timers: { fr: null, ar: null },
    seq: 0,          // supersede stale responses while typing fast

    init() {
        // Endpoint + initial content read from the DOM (SSR'd with old()).
        this.url    = this.$el.dataset.translateUrl || '';
        this.frText = this.$refs.fr?.value ?? '';
        this.arText = this.$refs.ar?.value ?? '';

        // Pick the initial direction: the side that already has content
        // drives, and after a failed validation the empty side gets
        // auto-filled (Google Translate restores its state the same way).
        if (this.frText.trim() !== '') {
            this.src = 'fr';
            if (this.arText.trim() === '') this.queue('fr', 'ar', 400);
        } else if (this.arText.trim() !== '') {
            this.src = 'ar';
            if (this.frText.trim() === '') this.queue('ar', 'fr', 400);
        }
    },

    /** x-on:input on a textarea */
    changed(from, value) {
        this[from + 'Text'] = value;

        // The first keystroke ever decides the direction; afterwards typing
        // in the target is only a free fix — the swap button is what flips
        // the direction, like the ⟲ arrows on Google Translate.
        this.src ??= from;

        if (this.paused || this.src !== from) return; // target edits never trigger

        // Live while typing: recentre the debounce timer on every keystroke.
        this.queue(from, from === 'fr' ? 'ar' : 'fr', 650);
    },

    queue(from, to, delay) {
        clearTimeout(this.timers[from]);
        this.timers[from] = setTimeout(() => this.sync(from, to), delay);
    },

    /** ⟲ — flip the driving language and re-sync the new target right away */
    swap() {
        clearTimeout(this.timers.fr);
        clearTimeout(this.timers.ar);
        this.paused = false; // swapping resumes auto-translation

        // No direction chosen yet: the side that already has content drives.
        this.src = this.src === 'fr' ? 'ar'
                 : this.src === 'ar' ? 'fr'
                 : (this.frText.trim() !== '' ? 'ar' : 'fr');

        this.seq++;  // any in-flight response from the old direction is stale
        const to = this.src === 'fr' ? 'ar' : 'fr';
        this.queue(this.src, to, 200);
    },

    /** ⏸ / ▶ — stop or resume auto-translation (manual mode in between) */
    togglePause() {
        this.paused = !this.paused;

        if (this.paused) {
            // Drop any pending debounced sync; in-flight responses are
            // discarded by the seq check inside sync().
            clearTimeout(this.timers.fr);
            clearTimeout(this.timers.ar);
            this.busyFr = false;
            this.busyAr = false;
        } else if (this.src) {
            // On resume, only fill an EMPTY target immediately — otherwise
            // the next source keystroke takes care of it.
            const to = this.src === 'fr' ? 'ar' : 'fr';
            if (this[to + 'Text'].trim() === '' && this[this.src + 'Text'].trim() !== '') {
                this.queue(this.src, to, 250);
            }
        }
    },

    /** Translate `from` → `to` (debounced, race-safe, cache-friendly) */
    async sync(from, to) {
        const text = this[from + 'Text'].trim();

        // The target is ALWAYS rewritten (Google Translate behaviour):
        // only the source keystrokes write it, so it can never block.
        if (text === '' || this.paused) return;

        const mySeq = ++this.seq;
        this[to + 'Busy'] = true;
        this[to + 'Error'] = false;

        try {
            const res = await fetch(this.url, {
                method: 'POST',
                headers: {
                    'Content-Type':  'application/json',
                    'Accept':        'application/json',
                    'X-CSRF-TOKEN':  document.querySelector('meta[name="csrf-token"]')?.content || '',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ text, from, to }),
            });

            if (!res.ok) throw new Error('translation failed');

            const data  = await res.json();
            const out   = (data.translation || '').trim();

            // A newer keystroke / paused state already superseded this response.
            if (mySeq !== this.seq || this.paused) return;

            this[to + 'Busy'] = false;

            if (out !== '' && out !== text) {
                this.$refs[to].value = out;   // update the DOM textarea
                this[to + 'Text']    = out;
            }
        } catch {
            if (mySeq === this.seq) {
                this[to + 'Busy']  = false;
                this[to + 'Error'] = true;
            }
        }
    },
}));


/* ═══════════════════════════════════════════════════════════════════════════
   SWEETALERT2 — moteur d'alertes global (admin + espace demandeur)
   ─────────────────────────────────────────────────────────────────────────
   1. Toasts flottants auto-destructibles : tout message flash de session
      (success / error / warning / info) apparaît en haut à droite et
      disparaît seul — voir <x-app-alerts> et #app-alerts.
   2. Boîtes de confirmation professionnelles : tout <form data-confirm>
      ou <a data-confirm> passe par SweetAlert2 au lieu du confirm() natif.
      Attributs optionnels : data-confirm-text, data-confirm-title,
      data-confirm-ok, data-cancel-btn, data-confirm-style (danger|warning|
      success|info|question), data-confirm-focus-cancel.
   ═══════════════════════════════════════════════════════════════════════════ */
(() => {
    const defaults = () => document.getElementById('app-alerts');
    const rtl = () => document.documentElement.getAttribute('dir') === 'rtl';

    /* Styles des boutons de confirmation par intention
       (cohérents avec les tokens ONPC : --color-error #BA1A1A,
       --color-primary #9E001F, --color-secondary #575F6B) */
    const STYLES = {
        danger:   { confirm: '#BA1A1A', cancel: '#575F6B', icon: 'warning' },
        warning:  { confirm: '#D97706', cancel: '#575F6B', icon: 'warning' },
        success:  { confirm: '#9E001F', cancel: '#575F6B', icon: 'question' },
        info:     { confirm: '#575F6B', cancel: '#575F6B', icon: 'question' },
        question: { confirm: '#9E001F', cancel: '#575F6B', icon: 'question' },
    };

    /* Icône vectorielle statique (Heroicons, MIT) — remplace le HUD animé
       de SweetAlert2 (coche/croix dessinées en « em », verts en dur) qui
       se casse hors de son gabarit par défaut. SVG net, coloré par
       --accent, jamais cassé. */
    const SVG_PATHS = {
        success:  '<path d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>',
        error:    '<path d="M9.75 9.75 14.25 14.25M14.25 9.75 9.75 14.25M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>',
        warning:  '<path d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z"/>',
        info:     '<path d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z"/>',
        question: '<path d="M9.879 7.519c1.171-1.025 3.023-1.025 4.242 0 1.172 1.025 1.172 2.687 0 3.712-.203.179-.43.326-.67.442-.745.361-1.45.999-1.45 1.827v.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 5.25h.008v.008H12v-.008Z"/>',
    };

    function paintSwalIcon(popup) {
        const el = popup.querySelector('.swal2-icon');
        if (!el) return;
        const kind = (el.className.match(/swal2-(success|error|warning|info|question)/) || [])[1] || 'info';
        el.classList.add('swal2-svg-icon'); // la CSS neutralise tout reste de HUD
        el.innerHTML = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${SVG_PATHS[kind] || SVG_PATHS.info}</svg>`;
    }

    /* ── 1. Toasts (haut-droite, auto-destruction, pause au survol) ── */
    const Toast = Swal.mixin({
        toast:             true,
        position:          'top-end',
        showConfirmButton: false,
        showCloseButton:   true,
        timer:             4500,
        timerProgressBar:  true,
        didOpen: (toast) => {
            toast.onmouseenter = Swal.stopTimer;
            toast.onmouseleave = Swal.resumeTimer;
        },
        customClass: {
            popup:           'swal2-toast-popup',
            icon:            'swal2-toast-icon',
            title:           'swal2-toast-title',
            htmlContainer:   'swal2-toast-body',
            timerProgressBar:'swal2-toast-progress',
            closeButton:     'swal2-toast-close',
        },
    });

    const AppToast = (type, message) => Toast.fire({ icon: type, title: message });
    window.AppToast = AppToast;

    /* ── 1bis. Annonces centrées (flash) — la même carte premium que les
       confirmations : bandeau dégradé, chip blanc, typographie centrale.
       Auto-destruction avec barre de progression, fermable à tout instant
       (clic dehors, Échap, bouton ×). Les toasts temps réel des
       notifications restent en coin d'écran. ── */
    const FLASH_ACCENTS = {
        success: { accent: '#9E001F', accent2: 'color-mix(in srgb, #9E001F 55%, #C8102E)' },
        error:   { accent: '#BA1A1A', accent2: 'color-mix(in srgb, #BA1A1A 82%, #000)' },
        warning: { accent: '#D97706', accent2: 'color-mix(in srgb, #D97706 82%, #000)' },
        info:    { accent: '#575F6B', accent2: 'color-mix(in srgb, #575F6B 84%, #000)' },
    };

    const Notice = Swal.mixin({
        toast: false, // centré, comme les confirmations
        timer: 4200,
        timerProgressBar: true,
        showConfirmButton: false,
        showCloseButton: true,
        allowOutsideClick: true,
        allowEscapeKey: true,
        heightAuto: false,
        didRender: (popup) => {
            /* Le markup de l'icône est déjà rendu ici → teinte immédiate */
            const icon = popup.querySelector('.swal2-icon')?.className
                .match(/swal2-(success|error|warning|info|question)/)?.[1] || 'info';
            const accent = FLASH_ACCENTS[icon] || FLASH_ACCENTS.info;
            popup.style.setProperty('--accent', accent.accent);
            popup.style.setProperty('--accent-2', accent.accent2);
        },
        willOpen: paintSwalIcon,
        customClass: {
            popup:            'swal2-confirm-popup swal2-notice-popup',
            icon:             'swal2-confirm-icon',
            title:            'swal2-confirm-title',
            htmlContainer:    'swal2-confirm-body',
            timerProgressBar: 'swal2-notice-progress',
            closeButton:      'swal2-notice-close',
        },
    });

    function fireFlashToasts() {
        const node = document.getElementById('app-flash-json');
        if (!node) return;
        try {
            const flash = JSON.parse(node.textContent);
            const items = Object.entries(flash)
                .filter(([type, message]) => ['success', 'error', 'warning', 'info'].includes(type) && message)
                .map(([type, message]) => () => Notice.fire({ icon: type, title: message }));

            /* Chaînées : la suivante s'affiche après fermeture de la
               précédente pour ne jamais empiler de modales au centre.
               Petit décalage pour laisser la page s'afficher d'abord. */
            setTimeout(() => items.reduce((p, step) => p.then(step), Promise.resolve()), 350);
        } catch (e) { /* JSON corrompu : on ignore silencieusement */ }
    }

    if (document.readyState !== 'loading') fireFlashToasts();
    else document.addEventListener('DOMContentLoaded', fireFlashToasts);

    /* Fin (2ᵉ stop) du dégradé de la bande d'accentuation, par intention */
    const ACCENT2 = {
        danger:   'color-mix(in srgb, #BA1A1A 82%, #000)',
        warning:  'color-mix(in srgb, #D97706 82%, #000)',
        success:  'color-mix(in srgb, #9E001F 55%, #C8102E)',
        question: 'color-mix(in srgb, #9E001F 55%, #C8102E)',
        info:     'color-mix(in srgb, #575F6B 84%, #000)',
    };

    /* ── 2. Boîte de confirmation — modale centrée à l'écran
       Carte institutionnelle (.swal2-confirm-popup : bande dégradée en
       haut dans la couleur de l'intention, icône ronde teintée, filet
       séparateur au-dessus des actions), centrée au milieu de la fenêtre
       avec voile assombri. buttonsStyling: false → la CSS pilote tout. ── */
    function confirmDialog(opts = {}) {
        const host = defaults();
        const style = STYLES[opts.style] || STYLES.info;
        const isDelete = opts.style === 'danger';
        const accentEnd = ACCENT2[opts.style] || ACCENT2.info;

        return Swal.fire({
            heightAuto:        false, // ne pas décaler la page avec un padding
            title: opts.title || (isDelete
                ? (host?.dataset.deleteTitle || 'Confirmer la suppression')
                : (host?.dataset.confirmTitle || 'Êtes-vous sûr ?')),
            text: opts.text || '',
            icon: opts.icon || style.icon,
            iconColor: style.confirm,
            showConfirmButton: true,
            confirmButtonText: opts.ok || (isDelete
                ? (host?.dataset.deleteOk || 'Oui, supprimer')
                : (host?.dataset.confirmOk || 'Oui, continuer')),
            showCancelButton: true,
            cancelButtonText: opts.cancel || (host?.dataset.confirmCancel || 'Annuler'),
            focusCancel: opts.focusCancel ?? true,
            buttonsStyling: false,
            reverseButtons: rtl(),
            allowOutsideClick: !opts.important,
            allowEscapeKey: !opts.important,
            /* Couleur d'intention portée au niveau de la carte : la bande
               dégradée du haut suit forcément la même teinte que le bouton. */
            didRender: (popup) => {
                popup.style.setProperty('--accent', style.confirm);
                popup.style.setProperty('--accent-2', accentEnd);
            },
            willOpen: paintSwalIcon,
            customClass: {
                popup:           'swal2-confirm-popup',
                icon:            'swal2-confirm-icon',
                title:           'swal2-confirm-title',
                htmlContainer:   'swal2-confirm-body',
                actions:         'swal2-confirm-actions',
                confirmButton:   `swal2-confirm-btn swal2-confirm-btn--${opts.style || 'info'}`,
                cancelButton:    'swal2-confirm-btn swal2-confirm-btn--cancel',
            },
        });
    }
    window.AppConfirm = confirmDialog;

    /* ── 3. Délégation globale : forms + liens avec data-confirm ── */
    document.addEventListener('submit', (e) => {
        const form = e.target.closest('form[data-confirm]');
        if (!form) return;
        if (form.dataset.swalConfirmed === 'true') {
            form.dataset.swalConfirmed = 'false'; // reset pour la navigation suivante
            return; // confirmation déjà donnée → laisser le submit passer
        }
        e.preventDefault();
        e.stopImmediatePropagation();
        confirmDialog({
            text: form.dataset.confirmText,
            title: form.dataset.confirmTitle,
            style: form.dataset.confirmStyle,
            ok: form.dataset.confirmOk,
            cancel: form.dataset.cancelBtn,
            focusCancel: form.dataset.confirmFocusCancel !== 'false',
        }).then((result) => {
            if (result.isConfirmed) {
                form.dataset.swalConfirmed = 'true';
                form.submit();
            }
        });
        return false;
    }, true); // capture : intercepter avant tout handler Alpine

    document.addEventListener('click', (e) => {
        const link = e.target.closest('a[data-confirm]');
        if (!link) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        confirmDialog({
            text: link.dataset.confirmText,
            title: link.dataset.confirmTitle,
            style: link.dataset.confirmStyle,
            ok: link.dataset.confirmOk,
            cancel: link.dataset.cancelBtn,
            focusCancel: link.dataset.confirmFocusCancel !== 'false',
        }).then((result) => {
            if (result.isConfirmed) window.location.href = link.href;
        });
        return false;
    }, true);
})();

/* ═══════════════════════════════════════════════════════════════════════════
   DATE INPUTS — always displayed and typed as dd/mm/yyyy
   ─────────────────────────────────────────────────────────────────────────
   Native <input type="date"> renders in the browser/OS locale (often
   mm/dd/yyyy), which cannot be forced. Flatpickr wraps every date input
   with an alt input that shows d/m/Y while the original (hidden) input
   keeps its Y-m-d value — so all Laravel validation, casts and database
   writes keep working unchanged.

   Works automatically for every <input type="date"> present on load and
   for any date input injected later (modals, Alpine x-for, AJAX).
   ═══════════════════════════════════════════════════════════════════════════ */
function initDatePickers(root = document) {
    const isArabic  = document.documentElement.getAttribute('lang')?.startsWith('ar');
    const locale    = isArabic ? Arabic : French;
    const placeholder = isArabic ? 'يي/شش/سسسس' : 'jj/mm/aaaa';

    const inputs = [];
    if (root.matches?.('input[type="date"]')) inputs.push(root);
    inputs.push(...(root.querySelectorAll?.('input[type="date"]') ?? []));

    inputs.forEach((input) => {
        if (input.dataset.datepickerReady) return;
        input.dataset.datepickerReady = '1';

        const min = input.getAttribute('min');
        const max = input.getAttribute('max');

        flatpickr(input, {
            altInput:      true,
            altFormat:     'd/m/Y',   // what the user sees / types
            dateFormat:    'Y-m-d',   // what the form submits
            allowInput:    true,      // keyboard entry in dd/mm/yyyy
            disableMobile: true,      // keep the dd/mm/yyyy field on mobile too
            locale,
            minDate:       min || undefined,
            maxDate:       max || undefined,
            onReady(_dates, _str, instance) {
                const alt = instance.altInput;
                if (!alt) return;
                if (!alt.placeholder) alt.placeholder = placeholder;
                alt.setAttribute('inputmode', 'numeric');
                alt.setAttribute('autocomplete', 'off');
                if (input.getAttribute('aria-label')) {
                    alt.setAttribute('aria-label', input.getAttribute('aria-label'));
                }

                // The original input becomes hidden, so point its <label>
                // at the visible alt input to keep clicks/focus working.
                if (input.id) {
                    alt.id = `${input.id}__display`;
                    const selector = `label[for="${window.CSS?.escape ? CSS.escape(input.id) : input.id}"]`;
                    document.querySelectorAll(selector).forEach((label) => {
                        label.setAttribute('for', alt.id);
                    });
                }
            },
        });
    });
}

window.initDatePickers = initDatePickers;

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => initDatePickers());
} else {
    initDatePickers();
}

// Catch date inputs rendered after page load (Alpine, modals, AJAX…)
if (typeof MutationObserver !== 'undefined') {
    new MutationObserver((mutations) => {
        mutations.forEach((mutation) => {
            mutation.addedNodes.forEach((node) => {
                if (node.nodeType === 1) initDatePickers(node);
            });
        });
    }).observe(document.documentElement, { childList: true, subtree: true });
}

/* ==================================================================
   Scroll reveal + spotlight for services showcase (and any [data-reveal])
   Respects prefers-reduced-motion; no-op without IntersectionObserver.
   ================================================================== */
(function initScrollRevealAndSpotlight() {
    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function revealAll(root = document) {
        root.querySelectorAll('[data-reveal]:not(.is-revealed)').forEach(el => el.classList.add('is-revealed'));
    }

    function initReveal() {
        const els = document.querySelectorAll('[data-reveal]');
        if (!els.length) return;

        if (prefersReducedMotion || !('IntersectionObserver' in window)) {
            revealAll();
            return;
        }

        const io = new IntersectionObserver((entries, observer) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-revealed');
                    observer.unobserve(entry.target);
                }
            });
        }, { threshold: 0.12, rootMargin: '0px 0px -8% 0px' });

        els.forEach(el => io.observe(el));
    }

    function initSpotlight() {
        if (prefersReducedMotion) return;
        if (!window.matchMedia('(hover: hover)').matches) return;

        document.querySelectorAll('.svc-card').forEach(card => {
            card.addEventListener('mousemove', (e) => {
                const rect = card.getBoundingClientRect();
                card.style.setProperty('--mx', `${e.clientX - rect.left}px`);
                card.style.setProperty('--my', `${e.clientY - rect.top}px`);
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => { initReveal(); initSpotlight(); });
    } else {
        initReveal();
        initSpotlight();
    }
})();

Alpine.start();
