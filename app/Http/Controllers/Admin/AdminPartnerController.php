<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Partner;
use App\Models\User;
use App\Services\PrivateImageStorage;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminPartnerController extends Controller
{
    public function index()
    {
        return view('admin.partners.index', ['partners' => Partner::with('user')->latest()->paginate(15)]);
    }

    public function create()
    {
        return view('admin.partners.form', ['partner' => new Partner(), 'isEdit' => false]);
    }

    public function store(Request $request, PrivateImageStorage $images)
    {
        $data = $request->validate([
            'business_name' => ['required', 'string', 'max:180'],
            'business_type' => ['required', 'in:restoran,hotel,retail,katering'],
            'nib_license' => ['required', 'string', 'max:80', 'unique:partners,nib_license'],
            'address' => ['required', 'string', 'max:2000'],
            'zone' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190', 'unique:partners,email', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:10', 'confirmed'],
            'status' => ['required', 'in:pending,verified,suspended'],
            'logo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'dimensions:max_width=3000,max_height=3000', 'max:2048'],
        ]);

        $plainPassword = $data['password'];
        unset($data['password']);
        $logoPath = $request->hasFile('logo')
            ? $images->store($request->file('logo'), 'user-logos', 2048, 3000, 'logo')
            : null;
        unset($data['logo']);

        try {
            [$partner, $user] = DB::transaction(function () use ($data, $logoPath, $plainPassword) {
                $partner = Partner::create($data);
                $user = User::create([
                    'user_type' => 'mitra',
                    'name' => $partner->business_name,
                    'email' => $partner->email,
                    'password' => $plainPassword,
                    'phone' => $partner->phone,
                    'logo_path' => $logoPath,
                    'status' => $partner->status,
                    'two_factor_enabled' => true,
                    'is_active' => true,
                ]);
                $partner->update(['user_id' => $user->id]);
                return [$partner, $user];
            });
        } catch (\Throwable $exception) {
            $images->delete($logoPath);
            throw $exception;
        }

        Audit::record($request, 'admin', 'partner_created', ['partner_id' => $partner->id, 'user_id' => $user->id, 'email' => $partner->email]);
        return redirect()->route('admin.partners.index')->with('status', 'Akun User jenis Mitra berhasil dibuat. Login aktif setelah status Verified.');
    }

    public function edit(Partner $partner)
    {
        $partner->load('user');
        return view('admin.partners.form', ['partner' => $partner, 'isEdit' => true]);
    }

    public function update(Request $request, Partner $partner, PrivateImageStorage $images)
    {
        $partner->load('user');
        abort_unless($partner->user, 409, 'Profil mitra belum terhubung ke akun User. Jalankan migrasi akun terpadu terlebih dahulu.');

        $data = $request->validate([
            'business_name' => ['required', 'string', 'max:180'],
            'business_type' => ['required', 'in:restoran,hotel,retail,katering'],
            'nib_license' => ['required', 'string', 'max:80', Rule::unique('partners', 'nib_license')->ignore($partner->id)],
            'address' => ['required', 'string', 'max:2000'],
            'zone' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190', Rule::unique('partners', 'email')->ignore($partner->id), Rule::unique('users', 'email')->ignore($partner->user->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['nullable', 'string', 'min:10', 'confirmed'],
            'status' => ['required', 'in:pending,verified,suspended'],
            'logo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'dimensions:max_width=3000,max_height=3000', 'max:2048'],
        ]);

        $password = $data['password'] ?? null;
        unset($data['password'], $data['logo']);
        $oldLogo = $partner->user->logo_path;
        $newLogo = $request->hasFile('logo')
            ? $images->store($request->file('logo'), 'user-logos', 2048, 3000, 'logo')
            : null;

        try {
            DB::transaction(function () use ($partner, $data, $password, $newLogo) {
                $partner->update($data);
                $userData = [
                    'name' => $data['business_name'],
                    'email' => $data['email'],
                    'phone' => $data['phone'] ?? null,
                    'status' => $data['status'],
                ];
                if ($password) {
                    $userData['password'] = $password;
                }
                if ($newLogo) {
                    $userData['logo_path'] = $newLogo;
                }
                $partner->user->update($userData);
            });
        } catch (\Throwable $exception) {
            $images->delete($newLogo);
            throw $exception;
        }

        if ($newLogo && $oldLogo) {
            $images->delete($oldLogo);
        }

        Audit::record($request, 'admin', 'partner_updated', ['partner_id' => $partner->id, 'user_id' => $partner->user_id, 'logo_updated' => (bool) $newLogo]);
        return redirect()->route('admin.partners.index')->with('status', 'Data User Mitra berhasil diperbarui.');
    }

    public function updateStatus(Request $request, Partner $partner)
    {
        $data = $request->validate(['status' => ['required', 'in:pending,verified,suspended']]);
        $oldStatus = $partner->status;
        DB::transaction(function () use ($partner, $data) {
            $partner->update(['status' => $data['status']]);
            $partner->user?->update(['status' => $data['status']]);
        });
        Audit::record($request, 'admin', 'partner_status_changed', [
            'partner_id' => $partner->id,
            'from' => $oldStatus,
            'to' => $data['status'],
        ]);

        return back()->with('status', 'Status akun User Mitra berhasil diperbarui.');
    }
}
