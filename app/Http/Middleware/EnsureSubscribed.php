<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EnsureSubscribed
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $user = Auth::user();


        // Bypass if global subscriptions are deactivated (Free Access Mode)
        if (!\App\Models\PlatformSetting::isSubscriptionEnabled()) {
            return $next($request);
        }

        // Bypass for superusers or users with active/trial subscriptions
        if ($user && ($user->is_superuser || $user->hasActiveSubscription() || $user->isInTrial())) {
            return $next($request);
        }

        // Handle JSON requests
        if ($request->expectsJson()) {
            return response()->json([
                'error' => !$user ? 'Unauthenticated' : 'Subscription required',
                'message' => !$user ? 'Please sign in to access this resource.' : 'Please subscribe to a plan to access this resource.'
            ], !$user ? 401 : 403);
        }

        if (!$user) {
            return redirect()->guest(route('login'));
        }

        // Redirect with message
        return redirect()->route('pricing')
            ->with('error', 'Please subscribe to a plan to access this dashboard feature.');
    }
}
