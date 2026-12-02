<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Temporary trainer accounts may only reach the formateur portal. The portal
 * itself additionally verifies that the account is attached to the session.
 */
class FormateurMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->isFormateur()) {
            return redirect()
                ->route('dashboard')
                ->with('error', __('training.formateur_portal_forbidden'));
        }

        return $next($request);
    }
}
