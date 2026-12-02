<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Temporary trainer accounts are not real users: they only exist to fill the
 * attendance sheets of the formations they are assigned to.
 *
 * This middleware therefore blocks every other web route (public requests,
 * dashboard, profile, settings…). Only the formateur portal, the locale
 * switcher and the logout action remain reachable.
 */
class RestrictFormateurAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->isFormateur() || $user->isAdministrator()) {
            return $next($request);
        }

        $allowed = $request->routeIs('formateur.*')
            || $request->routeIs('logout')
            || $request->routeIs('locale.*');

        if (! $allowed) {
            return redirect()
                ->route('formateur.index')
                ->with('warning', __('training.formateur_restricted'));
        }

        return $next($request);
    }
}
