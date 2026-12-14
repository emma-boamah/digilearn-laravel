<?php

namespace App\Http\Controllers;

abstract class Controller
{
    /**
     * Prevent login/OAuth intended redirects from landing on background AJAX/JSON endpoints.
     */
    protected function sanitizeIntendedUrl(): void
    {
        $intendedUrl = session('url.intended');
        if (!$intendedUrl) {
            return;
        }

        $intendedHost = parse_url($intendedUrl, PHP_URL_HOST);
        $allowedHosts = array_filter([
            request()->getHost(),
            parse_url((string) config('app.url'), PHP_URL_HOST),
        ]);
        if ($intendedHost && !in_array(strtolower($intendedHost), array_map('strtolower', $allowedHosts), true)) {
            session()->forget('url.intended');
            return;
        }

        $path = parse_url($intendedUrl, PHP_URL_PATH) ?? '';
        $blockedFragments = [
            '/check-saved',
            '/comments',
            '/user-notes',
            '/progress',
            '/heartbeat',
            '/violation',
            '/save',
            '/unsave',
            '/load-more-lessons',
            '/my-progress/refresh',
            '/ping',
            '/api/',
        ];

        foreach ($blockedFragments as $fragment) {
            if (str_contains($path, $fragment)) {
                session()->forget('url.intended');
                return;
            }
        }
    }
}
