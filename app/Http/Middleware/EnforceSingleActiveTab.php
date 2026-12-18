<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceSingleActiveTab
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = $this->guard($request);
        $active = $request->session()->get('security.active_tab.'.$guard);
        $provided = $request->header('X-Active-Tab')
            ?? $request->query('_tab')
            ?? $request->input('_tab');

        if ($active && (!is_string($provided) || !hash_equals($active, $provided))) {
            // Navigasi dokumen GET boleh dimuat agar tab baru (misalnya URL yang
            // ditempel di tab lain) dapat membuat klaim ID tab yang baru.
            // Request mutasi dan AJAX dari tab lama tetap ditolak.
            $accept = (string) $request->header('Accept', '');
            $isDocumentNavigation = $request->isMethod('GET')
                && !$request->expectsJson()
                && ($request->header('Sec-Fetch-Dest') === 'document' || str_contains($accept, 'text/html'));

            if (!$isDocumentNavigation) {
                if ($request->expectsJson()) {
                    return response()->json([
                        'message' => 'Sesi tab ini telah digantikan oleh tab yang lebih baru. Gunakan tab terakhir yang dibuka.',
                    ], 409);
                }
                return response()->view('errors.tab-inactive', [], 409);
            }

            // Jangan pernah mengirim halaman berisi data terlindungi ke tab yang
            // tokennya sudah lama. Berikan halaman perantara tanpa data; JS hanya
            // mengizinkan tab baru mengambil alih, sedangkan tab lama diblokir.
            return response()->view('errors.tab-claim', [
                'guard' => $guard,
                'targetUrl' => $request->getRequestUri(),
            ]);
        }

        return $next($request);
    }

    private function guard(Request $request): string
    {
        return str_starts_with($request->path(), 'sys-core-portal') ? 'admin'
            : (str_starts_with($request->path(), 'field-ops') ? 'officer'
                : 'user');
    }
}
