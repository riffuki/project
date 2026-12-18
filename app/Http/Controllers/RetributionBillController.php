<?php

namespace App\Http\Controllers;

use App\Models\RetributionBill;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RetributionBillController extends Controller
{
    public function index()
    {
        if (Auth::guard('user')->check() && Auth::guard('user')->user()->user_type === 'mitra') {
            $role = 'user';
            $partner = Auth::guard('user')->user()->partner;
            abort_unless($partner, 404);
            $query = RetributionBill::where('partner_id', $partner->id);
        } elseif (Auth::guard('officer')->check()) {
            $role = 'officer';
            $zone = Auth::guard('officer')->user()->assigned_zone;
            $query = RetributionBill::whereHas('partner', fn ($builder) => $builder->where('zone', $zone));
        } else {
            $role = 'admin';
            $query = RetributionBill::query();
        }

        return view('bills.index', [
            'role' => $role,
            'bills' => $query->with(['partner', 'officer', 'surplusReport'])->latest()->paginate(15),
        ]);
    }

    public function markPaid(Request $request, RetributionBill $bill)
    {
        $data = $request->validate(['payment_method' => ['required', 'in:cash,transfer,non_tunai']]);

        DB::transaction(function () use ($request, $bill, $data) {
            $lockedBill = RetributionBill::query()->whereKey($bill->getKey())->lockForUpdate()->firstOrFail();
            if ($lockedBill->payment_status !== 'unpaid') {
                throw ValidationException::withMessages(['payment_method' => 'Tagihan ini tidak lagi berstatus belum dibayar.']);
            }

            $lockedBill->update([
                'payment_status' => 'paid',
                'payment_method' => $data['payment_method'],
                'paid_at' => now(),
            ]);

            Audit::record($request, 'admin', 'retribution_bill_paid', [
                'bill_id' => $lockedBill->id,
                'invoice_number' => $lockedBill->invoice_number,
                'amount' => $lockedBill->total_amount,
            ]);
        });

        return back()->with('status', 'Pembayaran tagihan berhasil dicatat.');
    }
}
