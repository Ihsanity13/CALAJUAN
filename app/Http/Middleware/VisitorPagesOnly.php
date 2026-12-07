<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// PAGES FOR VISITORS AND GUESTS ONLY (the places directory, the trip planner).
// Business owners and admins use their accounts for their work, so they're sent
// to their own start page instead: admins to the dashboard, owners to My places.
class VisitorPagesOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ($user->isAdmin() || $user->isOwner())) {
            return redirect()->to($user->homeUrl());
        }

        return $next($request);
    }
}
