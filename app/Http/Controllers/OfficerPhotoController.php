<?php

namespace App\Http\Controllers;

use App\Models\Officer;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class OfficerPhotoController extends Controller
{
    public function show(Officer $officer)
    {
        abort_unless(Auth::guard('admin')->check(), 404); // Super Admin only in account management.
        return $this->fileResponse($officer);
    }


    public function showForRecipient(Officer $officer)
    {
        $user = Auth::guard('user')->user();
        $recipient = $user && $user->user_type === 'penerima' ? $user->recipient : null;
        abort_unless($recipient, 404);

        $hasDistribution = \App\Models\DistributionLog::query()
            ->where('officer_id', $officer->id)
            ->where('recipient_id', $recipient->id)
            ->exists();
        abort_unless($hasDistribution, 404);

        return $this->fileResponse($officer);
    }

    public function showOwn()
    {
        $officer = Auth::guard('officer')->user();
        abort_unless($officer, 404);
        return $this->fileResponse($officer);
    }

    private function fileResponse(Officer $officer)
    {
        $path = (string) $officer->photo_path;
        abort_unless(preg_match('#\Aofficer-photos/[A-Za-z0-9_-]{8,80}\.(?:jpe?g|png|webp)\z#i', $path) === 1, 404);
        $disk = Storage::disk('private');
        abort_unless($disk->exists($path), 404);
        $mime = $disk->mimeType($path) ?: '';
        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true), 404);

        return response()->file($disk->path($path), [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="officer-photo-'.$officer->id.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }
}
