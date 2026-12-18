<?php

namespace App\Http\Controllers;

use App\Services\PrivateImageStorage;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class UserProfileController extends Controller
{
    public function updateLogo(Request $request, PrivateImageStorage $images)
    {
        $request->validate([
            'logo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'dimensions:max_width=3000,max_height=3000', 'max:2048'],
        ]);

        $user = Auth::guard('user')->user();
        abort_unless($user, 403);
        $newPath = $images->store($request->file('logo'), 'user-logos', 2048, 3000, 'logo');
        $oldPath = $user->logo_path;
        try {
            $user->update(['logo_path' => $newPath]);
        } catch (\Throwable $exception) {
            $images->delete($newPath);
            throw $exception;
        }
        if ($oldPath) {
            $images->delete($oldPath);
        }

        Audit::record($request, 'user', 'institution_logo_updated', [
            'user_type' => $user->user_type,
            'user_profile_id' => $user->user_type === 'mitra' ? $user->partner?->id : $user->recipient?->id,
        ], (int) $user->id);

        return back()->with('status', 'Logo instansi berhasil diperbarui.');
    }
}
