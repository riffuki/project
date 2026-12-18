<?php

namespace App\Http\Controllers;

use App\Models\DistributionLog;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class DistributionProofController extends Controller
{
    public function show(DistributionLog $distributionLog)
    {
        $report = $distributionLog->surplusReport()->with('partner')->firstOrFail();

        if (Auth::guard('admin')->check()) {
            // Super Admin dapat melihat semua bukti.
        } elseif (Auth::guard('officer')->check()) {
            $officer = Auth::guard('officer')->user();
            abort_unless($report->partner?->zone === $officer->assigned_zone, 404);
        } elseif (Auth::guard('user')->check()) {
            $user = Auth::guard('user')->user();
            if ($user->user_type === 'mitra') {
                abort_unless($user->partner && (int) $report->partner_id === (int) $user->partner->id, 404);
            } elseif ($user->user_type === 'penerima') {
                abort_unless($user->recipient && (int) $distributionLog->recipient_id === (int) $user->recipient->id, 404);
            } else {
                abort(404);
            }
        } else {
            abort(404);
        }

        $path = (string) $distributionLog->proof_photo_path;
        abort_unless(
            preg_match('#\Adistribution-proofs/[A-Za-z0-9_-]{8,80}\.(?:jpe?g|png|webp)\z#i', $path) === 1,
            404
        );

        $disk = Storage::disk('private');
        abort_unless($disk->exists($path), 404, 'File bukti tidak ditemukan. Jalankan perintah pemindahan file lama jika ini foto sebelum pembaruan.');

        $mime = $disk->mimeType($path) ?: 'application/octet-stream';
        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
        abort_unless(in_array($mime, $allowedMimes, true), 404);

        $extension = match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        };

        return response()->file($disk->path($path), [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="distribution-proof-'.$distributionLog->getKey().'.'.$extension.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }
}
