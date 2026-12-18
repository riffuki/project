<?php

namespace App\Http\Controllers;

use App\Models\FoodCategory;
use App\Models\Recipient;
use App\Models\SurplusFoodReport;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SurplusFoodReportController extends Controller
{
    public function index()
    {
        if (Auth::guard('user')->check() && Auth::guard('user')->user()->user_type === 'mitra') {
            $role = 'user.mitra';
            $partner = Auth::guard('user')->user()->partner;
            abort_unless($partner, 404);
            $reports = SurplusFoodReport::where('partner_id', $partner->id);
        } elseif (Auth::guard('officer')->check()) {
            $role = 'officer';
            $zone = Auth::guard('officer')->user()->assigned_zone;
            $reports = SurplusFoodReport::whereHas('partner', fn ($query) => $query->where('zone', $zone));
        } else {
            $role = 'admin';
            $reports = SurplusFoodReport::query();
        }

        return view('reports.index', [
            'role' => $role,
            'reports' => $reports->with(['partner', 'foodCategory', 'bill'])->latest()->paginate(15),
        ]);
    }

    public function create()
    {
        return view('reports.create', ['categories' => FoodCategory::orderBy('name')->get()]);
    }

    public function store(Request $request)
    {
        $user = Auth::guard('user')->user();
        abort_unless($user && $user->user_type === 'mitra' && $user->partner, 404);
        $partner = $user->partner;
        abort_unless($partner && $partner->status === 'verified', 403);

        $data = $request->validate([
            'food_category_id' => ['required', 'exists:food_categories,id'],
            'food_name' => ['required', 'string', 'max:150'],
            'quantity_kg' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'condition' => ['required', 'in:layak_konsumsi,olahan_pakan,kompos'],
            'expired_estimate' => ['nullable', 'date', 'after_or_equal:now'],
            'pickup_schedule' => ['nullable', 'date', 'after:now'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $report = SurplusFoodReport::create($data + [
            'report_code' => 'SF-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)),
            'partner_id' => $partner->id,
            'status' => 'diajukan',
        ]);

        Audit::record($request, 'user', 'surplus_report_created', ['report_id' => $report->id, 'report_code' => $report->report_code]);
        return redirect()->route('user.mitra.reports.index')->with('status', 'Laporan makanan berlebih berhasil diajukan.');
    }


    public function edit(SurplusFoodReport $report)
    {
        $user = Auth::guard('user')->user();
        abort_unless($user && $user->user_type === 'mitra' && $user->partner, 404);
        $partner = $user->partner;
        abort_unless($partner && (int) $report->partner_id === (int) $partner->id, 404);
        abort_unless($report->status === 'diajukan', 403, 'Laporan hanya dapat diubah selama belum diverifikasi.');

        return view('reports.edit', [
            'report' => $report,
            'categories' => FoodCategory::orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, SurplusFoodReport $report)
    {
        $user = Auth::guard('user')->user();
        abort_unless($user && $user->user_type === 'mitra' && $user->partner, 404);
        $partner = $user->partner;
        abort_unless($partner && (int) $report->partner_id === (int) $partner->id, 404);
        $data = $request->validate([
            'food_category_id' => ['required', 'exists:food_categories,id'],
            'food_name' => ['required', 'string', 'max:150'],
            'quantity_kg' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'condition' => ['required', 'in:layak_konsumsi,olahan_pakan,kompos'],
            'expired_estimate' => ['nullable', 'date', 'after_or_equal:now'],
            'pickup_schedule' => ['nullable', 'date', 'after:now'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $report, $partner, $data) {
            $lockedReport = SurplusFoodReport::query()->whereKey($report->getKey())->lockForUpdate()->firstOrFail();
            abort_unless((int) $lockedReport->partner_id === (int) $partner->id, 404);
            abort_unless($lockedReport->status === 'diajukan', 403, 'Laporan hanya dapat diubah selama belum diverifikasi.');
            $before = $lockedReport->only(['food_category_id', 'food_name', 'quantity_kg', 'condition', 'expired_estimate', 'pickup_schedule']);
            $lockedReport->update($data);
            Audit::record($request, 'user', 'surplus_report_updated', [
                'report_id' => $lockedReport->id,
                'before' => $before,
                'after' => $lockedReport->only(['food_category_id', 'food_name', 'quantity_kg', 'condition', 'expired_estimate', 'pickup_schedule']),
            ]);
        });

        return redirect()->route('user.mitra.reports.show', $report)->with('status', 'Laporan berhasil diperbarui.');
    }

    public function destroy(Request $request, SurplusFoodReport $report)
    {
        $user = Auth::guard('user')->user();
        abort_unless($user && $user->user_type === 'mitra' && $user->partner, 404);
        $partner = $user->partner;
        abort_unless($partner && (int) $report->partner_id === (int) $partner->id, 404);

        DB::transaction(function () use ($request, $report, $partner) {
            $lockedReport = SurplusFoodReport::query()->whereKey($report->getKey())->lockForUpdate()->firstOrFail();
            abort_unless((int) $lockedReport->partner_id === (int) $partner->id, 404);
            abort_unless($lockedReport->status === 'diajukan', 403, 'Laporan yang sudah diproses tidak dapat dihapus.');

            Audit::record($request, 'user', 'surplus_report_deleted', [
                'report_id' => $lockedReport->id,
                'report_code' => $lockedReport->report_code,
            ]);
            $lockedReport->delete();
        });

        return redirect()->route('user.mitra.reports.index')->with('status', 'Laporan draft berhasil dihapus.');
    }

    public function show(SurplusFoodReport $report)
    {
        if (Auth::guard('user')->check() && Auth::guard('user')->user()->user_type === 'mitra') {
            $user = Auth::guard('user')->user();
            abort_unless($user->partner && (int) $report->partner_id === (int) $user->partner->id, 404);
            $role = 'user.mitra';
        } elseif (Auth::guard('officer')->check()) {
            abort_unless($report->partner?->zone === Auth::guard('officer')->user()->assigned_zone, 403);
            $role = 'officer';
        } else {
            $role = 'admin';
        }

        $report->load(['partner', 'foodCategory', 'bill', 'distributionLogs.officer', 'distributionLogs.recipient']);
        $recipients = $role === 'officer' ? Recipient::where('is_active', true)->where('zone', Auth::guard('officer')->user()->assigned_zone)->orderBy('name')->get() : collect();
        return view('reports.show', compact('report', 'role', 'recipients'));
    }
}
