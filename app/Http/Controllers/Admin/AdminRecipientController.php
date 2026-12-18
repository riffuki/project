<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Recipient;
use App\Models\User;
use App\Services\PrivateImageStorage;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminRecipientController extends Controller
{
    public function index()
    {
        return view('admin.recipients.index', ['recipients' => Recipient::with('user')->latest()->paginate(15)]);
    }

    public function create()
    {
        return view('admin.recipients.form', ['recipient' => new Recipient(), 'isEdit' => false]);
    }

    public function store(Request $request, PrivateImageStorage $images)
    {
        $data = $this->validatedData($request, null, true);
        $logoPath = $request->hasFile('logo')
            ? $images->store($request->file('logo'), 'user-logos', 2048, 3000, 'logo')
            : null;

        try {
            [$recipient, $user] = DB::transaction(function () use ($data, $logoPath) {
                $recipient = Recipient::create($data['profile'] + ['is_active' => true]);
                $user = User::create([
                    'user_type' => 'penerima',
                    'name' => $recipient->name,
                    'email' => $data['email'],
                    'password' => $data['password'],
                    'phone' => $recipient->phone,
                    'logo_path' => $logoPath,
                    'two_factor_enabled' => true,
                    'is_active' => true,
                ]);
                $recipient->update(['user_id' => $user->id]);
                return [$recipient, $user];
            });
        } catch (\Throwable $exception) {
            $images->delete($logoPath);
            throw $exception;
        }

        Audit::record($request, 'admin', 'recipient_created', ['recipient_id' => $recipient->id, 'user_id' => $user->id]);
        return redirect()->route('admin.recipients.index')->with('status', 'Akun User jenis Penerima berhasil dibuat.');
    }

    public function edit(Recipient $recipient)
    {
        $recipient->load('user');
        return view('admin.recipients.form', ['recipient' => $recipient, 'isEdit' => true]);
    }

    public function update(Request $request, Recipient $recipient, PrivateImageStorage $images)
    {
        $recipient->load('user');
        $data = $this->validatedData($request, $recipient, false);
        if (! $recipient->user && blank($data['password'])) {
            return back()->withErrors(['password' => 'Tentukan kata sandi awal untuk membuat akun User Penerima.'])->withInput();
        }

        $oldLogo = $recipient->user?->logo_path;
        $newLogo = $request->hasFile('logo')
            ? $images->store($request->file('logo'), 'user-logos', 2048, 3000, 'logo')
            : null;

        try {
            DB::transaction(function () use ($recipient, $data, $newLogo) {
                $recipient->update($data['profile']);
                if ($recipient->user) {
                    $userData = [
                        'name' => $data['profile']['name'],
                        'email' => $data['email'],
                        'phone' => $data['profile']['phone'] ?? null,
                        'is_active' => $recipient->is_active,
                    ];
                    if (! blank($data['password'])) {
                        $userData['password'] = $data['password'];
                    }
                    if ($newLogo) {
                        $userData['logo_path'] = $newLogo;
                    }
                    $recipient->user->update($userData);
                } else {
                    $user = User::create([
                        'user_type' => 'penerima',
                        'name' => $data['profile']['name'],
                        'email' => $data['email'],
                        'password' => $data['password'],
                        'phone' => $data['profile']['phone'] ?? null,
                        'logo_path' => $newLogo,
                        'two_factor_enabled' => true,
                        'is_active' => (bool) $recipient->is_active,
                    ]);
                    $recipient->update(['user_id' => $user->id]);
                }
            });
        } catch (\Throwable $exception) {
            $images->delete($newLogo);
            throw $exception;
        }

        if ($newLogo && $oldLogo) {
            $images->delete($oldLogo);
        }

        Audit::record($request, 'admin', 'recipient_updated', ['recipient_id' => $recipient->id, 'logo_updated' => (bool) $newLogo]);
        return redirect()->route('admin.recipients.index')->with('status', 'Data User Penerima berhasil diperbarui.');
    }

    public function toggleActive(Request $request, Recipient $recipient)
    {
        $recipient->update(['is_active' => ! $recipient->is_active]);
        $recipient->user?->update(['is_active' => $recipient->is_active]);
        Audit::record($request, 'admin', 'recipient_active_status_changed', [
            'recipient_id' => $recipient->id,
            'is_active' => $recipient->is_active,
        ]);

        return back()->with('status', $recipient->is_active ? 'Akun User Penerima diaktifkan.' : 'Akun User Penerima dinonaktifkan.');
    }

    private function validatedData(Request $request, ?Recipient $recipient, bool $creating): array
    {
        $userId = $recipient?->user?->id;
        $emailRules = ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($userId)];

        $profile = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'recipient_type' => ['required', 'in:panti_asuhan,bank_makanan,peternak,pengolah_kompos'],
            'address' => ['required', 'string', 'max:2000'],
            'contact_person' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'zone' => ['required', 'string', 'max:150'],
            'email' => $emailRules,
            'password' => [$creating || ! $recipient?->user ? 'required' : 'nullable', 'string', 'min:10', 'confirmed'],
            'logo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'dimensions:max_width=3000,max_height=3000', 'max:2048'],
        ]);

        $email = $profile['email'];
        $password = $profile['password'] ?? null;
        unset($profile['email'], $profile['password'], $profile['logo']);
        return ['profile' => $profile, 'email' => $email, 'password' => $password];
    }
}
