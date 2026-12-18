<?php

namespace App\Http\Controllers;

use App\Services\PrivateImageStorage;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class OfficerProfileController extends Controller
{
    public function updatePhoto(Request $request, PrivateImageStorage $images)
    {
        $request->validate([
            'photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'dimensions:max_width=6000,max_height=6000', 'max:5120'],
        ]);

        $officer = Auth::guard('officer')->user();
        abort_unless($officer, 403);
        $newPath = $images->store($request->file('photo'), 'officer-photos', 5120, 6000, 'photo');
        $oldPath = $officer->photo_path;
        try {
            $officer->update(['photo_path' => $newPath]);
        } catch (\Throwable $exception) {
            $images->delete($newPath);
            throw $exception;
        }
        if ($oldPath) {
            $images->delete($oldPath);
        }

        Audit::record($request, 'officer', 'profile_photo_updated', ['officer_id' => $officer->id]);
        return back()->with('status', 'Foto profil admin operasional berhasil diperbarui.');
    }
}
