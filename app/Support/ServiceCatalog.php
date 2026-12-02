<?php

namespace App\Support;

/**
 * Single source of truth for the public catalogue of ONPC services.
 *
 * Each entry maps a service to its translation keys, iconography, accent
 * colour, status badge and target route. Used by the enhanced services
 * showcase on the welcome page and on the standalone /service page.
 */
class ServiceCatalog
{
    /** Services currently open to citizens. */
    public static function available(): array
    {
        return [
            [
                'key' => 'prevention-certificate',
                'name' => 'services.prevention_certificate',
                'desc' => 'services.prevention_certificate.desc',
                'icon' => 'fact_check',
                'route' => 'prevention-requests.create',
                'badge' => 'available',
                'accent' => '#9e001f',
                'accent_dark' => '#ff6b7f',
            ],
            [
                'key' => 'preventive-presence',
                'name' => 'services.preventive_presence',
                'desc' => 'services.preventive_presence.desc',
                'icon' => 'visibility',
                'route' => 'preventive-presence.create',
                'badge' => 'available',
                'accent' => '#047857',
                'accent_dark' => '#34d399',
            ],
            [
                'key' => 'rescue-certificate',
                'name' => 'services.rescue_certificate',
                'desc' => 'services.rescue_certificate.desc',
                'icon' => 'health_and_safety',
                'route' => 'rescue-certificates.create',
                'badge' => 'free',
                'accent' => '#b91c1c',
                'accent_dark' => '#f87171',
            ],
            [
                'key' => 'training',
                'name' => 'services.training',
                'desc' => 'services.training.desc',
                'icon' => 'school',
                'route' => 'training.create',
                'badge' => 'paid',
                'accent' => '#0369a1',
                'accent_dark' => '#38bdf8',
            ],
            [
                'key' => 'special-interventions',
                'name' => 'services.special_interventions',
                'desc' => 'services.special_interventions.desc',
                'icon' => 'build',
                'route' => 'special-interventions.create',
                'badge' => 'paid',
                'accent' => '#c2410c',
                'accent_dark' => '#fb923c',
            ],
            [
                'key' => 'building-works-declaration',
                'name' => 'services.building_works_declaration.short',
                'desc' => 'services.building_works_declaration.desc',
                'icon' => 'engineering',
                'route' => 'building-works-declarations.create',
                'badge' => 'free',
                'accent' => '#b45309',
                'accent_dark' => '#fbbf24',
            ],
            [
                'key' => 'safety-file-public',
                'name' => 'services.safety_file_public',
                'desc' => 'services.safety_file_public.desc',
                'icon' => 'apartment',
                'route' => 'safety-file-public.create',
                'badge' => 'free',
                'accent' => '#0369a1',
                'accent_dark' => '#38bdf8',
            ],
            [
                'key' => 'internal-intervention-plan',
                'name' => 'services.internal_intervention_plan',
                'desc' => 'services.internal_intervention_plan.desc',
                'icon' => 'architecture',
                'route' => 'internal-intervention-plan.create',
                'badge' => 'free',
                'accent' => '#6d28d9',
                'accent_dark' => '#a78bfa',
            ],
            [
                'key' => 'safety-file-hazardous',
                'name' => 'services.safety_file_hazardous',
                'desc' => 'services.safety_file_hazardous.desc',
                'icon' => 'report',
                'route' => 'safety-file-hazardous.create',
                'badge' => 'free',
                'accent' => '#c2410c',
                'accent_dark' => '#fb923c',
            ],
        ];
    }

    /** Services announced but not yet open. */
    public static function upcoming(): array
    {
        return [
            [
                'key' => 'volunteering',
                'name' => 'services.volunteering',
                'desc' => 'services.volunteering.desc',
                'icon' => 'volunteer_activism',
                'accent' => '#6b7280',
                'accent_dark' => '#9ca3af',
            ],
        ];
    }

    /** Number of currently available services. */
    public static function count(): int
    {
        return count(self::available());
    }
}
