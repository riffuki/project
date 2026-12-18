<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class UserLogoController extends Controller
{
    public function show(User $user)
    {
        $allowed = Auth::guard('admin')->check()
            || (Auth::guard('user')->check() && (int) Auth::guard('user')->id() === (int) $user->id);

        if (! $allowed && Auth::guard('officer')->check()) {
            $zone = Auth::guard('officer')->user()->assigned_zone;
            $allowed = ($user->user_type === 'mitra' && $user->partner?->zone === $zone)
                || ($user->user_type === 'penerima' && $user->recipient?->zone === $zone);
        }
        abort_unless($allowed, 404);

        $path = (string) $user->logo_path;
        abort_unless(preg_match('#\Auser-logos/[A-Za-z0-9_-]{8,80}\.(?:jpe?g|png|webp)\z#i', $path) === 1, 404);
        $disk = Storage::disk('private');
        abort_unless($disk->exists($path), 404);
        $mime = $disk->mimeType($path) ?: '';
        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true), 404);

        return response()->file($disk->path($path), [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="user-logo-'.$user->id.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }
}
