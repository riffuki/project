<?php

namespace App\Http\Controllers;

use App\Models\DistributionLog;
use App\Models\Recipient;
use App\Models\SurplusFoodReport;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class DistributionLogController extends Controller
{
    public function store(Request $request, SurplusFoodReport $report)
    {
        $data = $request->validate([
            'recipient_id' => ['required', 'integer', 'exists:recipients,id'],
            'distributed_weight_kg' => ['required', 'numeric', 'gt:0'],
            'proof_photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'dimensions:max_width=6000,max_height=6000', 'max:5120'],
            'distributed_at' => ['required', 'date', 'before_or_equal:now'],
        ]);

        $officer = Auth::guard('officer')->user();
        $recipient = Recipient::whereKey($data['recipient_id'])->where('is_active', true)->firstOrFail();
        abort_unless($recipient->zone === $officer->assigned_zone, 403, 'Penerima berada di luar zona tugas petugas.');
        $photoPath = null;

        try {
            DB::transaction(function () use ($request, $report, $officer, $recipient, $data, &$photoPath) {
                // Lock the parent report so concurrent distribution requests cannot exceed its weight.
                $lockedReport = SurplusFoodReport::query()->whereKey($report->getKey())->lockForUpdate()->firstOrFail();
                $lockedReport->load('partner');

                abort_unless($lockedReport->partner?->zone === $officer->assigned_zone, 403);
                abort_unless($lockedReport->status === 'ditarik', 422, 'Laporan harus berstatus ditarik sebelum distribusi dicatat.');

                $alreadyDistributed = (float) $lockedReport->distributionLogs()->sum('distributed_weight_kg');
                $requestedWeight = (float) $data['distributed_weight_kg'];
                $remaining = (float) $lockedReport->quantity_kg - $alreadyDistributed;

                if ($requestedWeight > $remaining) {
                    throw ValidationException::withMessages([
                        'distributed_weight_kg' => 'Berat distribusi melebihi sisa berat laporan ('.number_format(max(0, $remaining), 2, ',', '.').' kg).',
                    ]);
                }

                if ($request->hasFile('proof_photo')) {
                    $uploadedPhoto = $request->file('proof_photo');
                    $extension = match ($uploadedPhoto->getMimeType()) {
                        'image/jpeg' => 'jpg',
                        'image/png' => 'png',
                        'image/webp' => 'webp',
                        default => throw ValidationException::withMessages([
                            'proof_photo' => 'Format foto tidak didukung. Gunakan JPG, PNG, atau WebP.',
                        ]),
                    };

                    // Nama acak dari server; file disimpan di storage/app/private, bukan public/storage.
                    $photoPath = $uploadedPhoto->storeAs(
                        'distribution-proofs',
                        Str::uuid().'.'.$extension,
                        'private'
                    );

                    if (! $photoPath) {
                        throw new \RuntimeException('Foto bukti gagal disimpan ke penyimpanan privat.');
                    }
                }

                DistributionLog::create([
                    'surplus_report_id' => $lockedReport->id,
                    'officer_id' => $officer->id,
                    'recipient_id' => $recipient->id,
                    // Keep the snapshot columns for older reports and historical displays.
                    'recipient_name' => $recipient->name,
                    'recipient_type' => $recipient->recipient_type,
                    'distributed_weight_kg' => $requestedWeight,
                    'proof_photo_path' => $photoPath,
                    'distributed_at' => $data['distributed_at'],
                    'confirmation_required' => true,
                ]);

                if ($alreadyDistributed + $requestedWeight >= (float) $lockedReport->quantity_kg) {
                    $lockedReport->update(['status' => 'selesai']);
                }

                Audit::record($request, 'officer', 'distribution_recorded', [
                    'report_id' => $lockedReport->id,
                    'recipient_id' => $recipient->id,
                    'recipient_type' => $recipient->recipient_type,
                    'distributed_weight_kg' => $requestedWeight,
                ]);
            });
        } catch (Throwable $exception) {
            if ($photoPath) {
                Storage::disk('private')->delete($photoPath);
            }
            throw $exception;
        }

        return redirect()->route('officer.reports.show', $report)->with('status', 'Distribusi berhasil dicatat.');
    }
}
