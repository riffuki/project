<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class EnforceHttpsAndSecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = base64_encode(random_bytes(18));
        View::share('cspNonce', $nonce);

        if (app()->environment('production') && config('security.force_https') && ! $request->isSecure()) {
            // Gunakan host dari APP_URL, bukan Host header request, untuk menghindari host-header poisoning.
            $baseUrl = rtrim((string) config('app.url'), '/');
            $httpsBaseUrl = preg_replace('/^http:\\/\\//i', 'https://', $baseUrl);
            $response = redirect()->to($httpsBaseUrl.$request->getRequestUri(), 308);
        } else {
            $response = $next($request);
        }

        $policy = [
            "default-src 'self'",
            "base-uri 'self'",
            "object-src 'none'",
            "frame-ancestors 'self'",
            "form-action 'self'",
            "script-src 'self' 'nonce-{$nonce}' https://cdn.jsdelivr.net https://challenges.cloudflare.com",
            "style-src 'self' 'nonce-{$nonce}' https://cdn.jsdelivr.net",
            // Komponen Bootstrap masih menggunakan beberapa atribut style statis.
            "style-src-attr 'unsafe-inline'",
            "img-src 'self' data: blob:",
            "font-src 'self' https://cdn.jsdelivr.net data:",
            "connect-src 'self' https://challenges.cloudflare.com",
            "frame-src https://challenges.cloudflare.com",
            "worker-src 'self' blob:",
            "manifest-src 'self'",
        ];

        if (app()->environment('production') && $request->isSecure()) {
            $policy[] = 'upgrade-insecure-requests';
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        if (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', implode('; ', $policy));
        }
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->headers->set('X-Permitted-Cross-Domain-Policies', 'none');
        $response->headers->remove('X-Powered-By');
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    }
}
