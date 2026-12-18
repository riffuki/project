<?php

namespace App\Http\Controllers;

use App\Models\DistributionLog;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DistributionReceiptController extends Controller
{
    public function index()
    {
        $recipient = Auth::guard('user')->user()?->recipient;
        abort_unless($recipient, 404);

        $distributions = DistributionLog::query()
            ->where('recipient_id', $recipient->id)
            ->with(['surplusReport.partner', 'officer'])
            ->latest('distributed_at')
            ->paginate(15);

        return view('user.recipient-distributions', compact('distributions'));
    }

    public function confirm(Request $request, DistributionLog $distributionLog)
    {
        $user = Auth::guard('user')->user();
        $recipient = $user?->recipient;
        abort_unless($recipient && (int) $distributionLog->recipient_id === (int) $recipient->id && $distributionLog->confirmation_required, 404);

        DB::transaction(function () use ($request, $distributionLog, $recipient, $user) {
            $locked = DistributionLog::query()->whereKey($distributionLog->getKey())->lockForUpdate()->firstOrFail();
            abort_unless((int) $locked->recipient_id === (int) $recipient->id && $locked->confirmation_required, 404);
            if ($locked->received_confirmed_at) {
                throw ValidationException::withMessages(['confirmation' => 'Penerimaan ini sudah pernah dikonfirmasi.']);
            }

            $locked->update([
                'received_confirmed_at' => now(),
                'received_confirmation_user_id' => $user->id,
            ]);

            Audit::record($request, 'user', 'distribution_received_confirmed', [
                'distribution_log_id' => $locked->id,
                'report_id' => $locked->surplus_report_id,
                'recipient_id' => $recipient->id,
            ], (int) $user->id);
        });

        return back()->with('status', 'Penerimaan makanan berhasil dikonfirmasi. Terima kasih.');
    }
}
