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
