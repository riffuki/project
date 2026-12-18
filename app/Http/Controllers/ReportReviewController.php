<?php

namespace App\Http\Controllers;

use App\Models\RetributionBill;
use App\Models\SurplusFoodReport;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ReportReviewController extends Controller
{
    public function updateAsOfficer(Request $request, SurplusFoodReport $report)
    {
        $officer = Auth::guard('officer')->user();
        abort_unless($report->partner?->zone === $officer->assigned_zone, 403);
        return $this->changeStatus($request, $report, 'officer');
    }

    public function updateAsAdmin(Request $request, SurplusFoodReport $report)
    {
        return $this->changeStatus($request, $report, 'admin');
    }

    private function changeStatus(Request $request, SurplusFoodReport $report, string $guard)
    {
        $data = $request->validate([
            'status' => ['required', 'in:diverifikasi,ditarik,ditolak'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $report, $data, $guard) {
            $lockedReport = SurplusFoodReport::query()->whereKey($report->getKey())->lockForUpdate()->firstOrFail();

            if ($guard === 'officer') {
                $lockedReport->load('partner');
                abort_unless($lockedReport->partner?->zone === Auth::guard('officer')->user()->assigned_zone, 403);
            }

            $transitions = [
                'diajukan' => ['diverifikasi', 'ditolak'],
                'diverifikasi' => ['ditarik'],
                // 'selesai' is only reached after all report weight has been distributed.
                'ditarik' => [],
                'selesai' => [],
                'ditolak' => [],
            ];

            if (! in_array($data['status'], $transitions[$lockedReport->status] ?? [], true)) {
                throw ValidationException::withMessages(['status' => 'Perubahan status tidak sesuai alur verifikasi.']);
            }

            $oldStatus = $lockedReport->status;
            $lockedReport->update(['status' => $data['status'], 'notes' => $data['notes'] ?? $lockedReport->notes]);

            if ($data['status'] === 'diverifikasi') {
                $lockedReport->loadMissing('foodCategory');
                $rate = (float) $lockedReport->foodCategory->base_retribution_rate_per_kg;
                $weight = (float) $lockedReport->quantity_kg;

                RetributionBill::firstOrCreate(
                    ['surplus_report_id' => $lockedReport->id],
                    [
                        'invoice_number' => 'RET-'.now()->format('Ymd').'-'.Str::upper(Str::random(7)),
                        'partner_id' => $lockedReport->partner_id,
                        'officer_id' => $guard === 'officer' ? Auth::guard('officer')->id() : null,
                        'total_weight_kg' => $weight,
                        'rate_applied' => $rate,
                        'total_amount' => round($weight * $rate, 2),
                        'payment_status' => 'unpaid',
                    ]
                );
            }

            Audit::record($request, $guard, 'surplus_report_status_changed', [
                'report_id' => $lockedReport->id,
                'from' => $oldStatus,
                'to' => $data['status'],
            ]);
        });

        return redirect()->route($guard.'.reports.show', $report)->with('status', 'Status laporan berhasil diperbarui.');
    }
}
