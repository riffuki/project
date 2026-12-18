<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Officer;
use App\Services\PrivateImageStorage;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminOfficerController extends Controller
{
    public function index()
    {
        return view('admin.officers.index', ['officers' => Officer::latest()->paginate(15)]);
    }

    public function create()
    {
        return view('admin.officers.form', ['officer' => new Officer(), 'isEdit' => false]);
    }

    public function store(Request $request, PrivateImageStorage $images)
    {
        $data = $request->validate([
            'nip_code' => ['required', 'string', 'max:40', 'unique:officers,nip_code'],
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190', 'unique:officers,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'assigned_zone' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string', 'min:10', 'confirmed'],
            'photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'dimensions:max_width=6000,max_height=6000', 'max:5120'],
        ]);

        $photoPath = $request->hasFile('photo')
            ? $images->store($request->file('photo'), 'officer-photos', 5120, 6000, 'photo')
            : null;
        unset($data['photo']);

        try {
            $officer = DB::transaction(function () use ($data, $photoPath) {
                return Officer::create($data + [
                    'photo_path' => $photoPath,
                    'two_factor_enabled' => true,
                    'is_active' => true,
                ]);
            });
        } catch (\Throwable $exception) {
            $images->delete($photoPath);
            throw $exception;
        }

        Audit::record($request, 'admin', 'officer_created', ['officer_id' => $officer->id, 'email' => $officer->email]);
        return redirect()->route('admin.officers.index')->with('status', 'Admin operasional berhasil ditambahkan. Berikan email dan kata sandi awal secara aman.');
    }

    public function edit(Officer $officer)
    {
        return view('admin.officers.form', ['officer' => $officer, 'isEdit' => true]);
    }

    public function update(Request $request, Officer $officer, PrivateImageStorage $images)
    {
        $data = $request->validate([
            'nip_code' => ['required', 'string', 'max:40', Rule::unique('officers', 'nip_code')->ignore($officer->id)],
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190', Rule::unique('officers', 'email')->ignore($officer->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'assigned_zone' => ['required', 'string', 'max:150'],
            'password' => ['nullable', 'string', 'min:10', 'confirmed'],
            'photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'dimensions:max_width=6000,max_height=6000', 'max:5120'],
        ]);

        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }
        unset($data['photo']);

        $oldPath = $officer->photo_path;
        $newPath = $request->hasFile('photo')
            ? $images->store($request->file('photo'), 'officer-photos', 5120, 6000, 'photo')
            : null;

        try {
            DB::transaction(function () use ($officer, $data, $newPath) {
                $officer->update($data + ($newPath ? ['photo_path' => $newPath] : []));
            });
        } catch (\Throwable $exception) {
            $images->delete($newPath);
            throw $exception;
        }

        if ($newPath && $oldPath) {
            $images->delete($oldPath);
        }

        Audit::record($request, 'admin', 'officer_updated', ['officer_id' => $officer->id, 'photo_updated' => (bool) $newPath]);
        return redirect()->route('admin.officers.index')->with('status', 'Data admin operasional berhasil diperbarui.');
    }

    public function toggleActive(Request $request, Officer $officer)
    {
        $officer->update(['is_active' => ! $officer->is_active]);
        Audit::record($request, 'admin', 'officer_active_status_changed', [
            'officer_id' => $officer->id,
            'is_active' => $officer->is_active,
        ]);

        return back()->with('status', $officer->is_active ? 'Akun admin operasional diaktifkan.' : 'Akun admin operasional dinonaktifkan.');
    }
}
