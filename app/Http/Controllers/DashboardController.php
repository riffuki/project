<?php

namespace App\Http\Controllers;

use App\Models\DistributionLog;
use App\Models\Partner;
use App\Models\RetributionBill;
use App\Models\SurplusFoodReport;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function admin()
    {
        return view('dashboard.admin', [
            'partnersCount' => Partner::count(),
            'userAccountsCount' => User::count(),
            'recipientUserAccountsCount' => User::where('user_type', 'penerima')->count(),
            'pendingPartners' => Partner::where('status', 'pending')->count(),
            'reportsCount' => SurplusFoodReport::count(),
            'pendingReports' => SurplusFoodReport::where('status', 'diajukan')->count(),
            'unpaidBills' => RetributionBill::where('payment_status', 'unpaid')->count(),
            'unpaidAmount' => RetributionBill::where('payment_status', 'unpaid')->sum('total_amount'),
            'recentReports' => SurplusFoodReport::with(['partner', 'foodCategory'])->latest()->limit(8)->get(),
        ]);
    }

    // Admin operasional (sebelumnya disebut Petugas Lapangan).
    public function officer()
    {
        $officer = Auth::guard('officer')->user();
        $reports = SurplusFoodReport::whereHas('partner', fn ($query) => $query->where('zone', $officer->assigned_zone));
        return view('dashboard.officer', [
            'assignedZone' => $officer->assigned_zone,
            'pendingReports' => (clone $reports)->where('status', 'diajukan')->count(),
            'verifiedReports' => (clone $reports)->where('status', 'diverifikasi')->count(),
            'pickupReports' => (clone $reports)->where('status', 'ditarik')->count(),
            'recentReports' => (clone $reports)->with('partner')->latest()->limit(8)->get(),
            'officer' => $officer,
        ]);
    }

    public function userHome()
    {
        $user = Auth::guard('user')->user();
        abort_unless($user, 403);

        return $user->user_type === 'mitra'
            ? redirect()->route('user.mitra.dashboard')
            : redirect()->route('user.penerima.dashboard');
    }

    public function mitra()
    {
        $user = Auth::guard('user')->user();
        abort_unless($user && $user->user_type === 'mitra' && $user->partner, 404);
        $partner = $user->partner;

        return view('dashboard.partner', [
            'user' => $user,
            'partner' => $partner,
            'reportsCount' => SurplusFoodReport::where('partner_id', $partner->id)->count(),
            'pendingReports' => SurplusFoodReport::where('partner_id', $partner->id)->whereIn('status', ['diajukan', 'diverifikasi'])->count(),
            'completedReports' => SurplusFoodReport::where('partner_id', $partner->id)->where('status', 'selesai')->count(),
            'unpaidAmount' => RetributionBill::where('partner_id', $partner->id)->where('payment_status', 'unpaid')->sum('total_amount'),
            'recentReports' => SurplusFoodReport::where('partner_id', $partner->id)->with('foodCategory')->latest()->limit(8)->get(),
        ]);
    }

    public function recipient()
    {
        $user = Auth::guard('user')->user();
        abort_unless($user && $user->user_type === 'penerima' && $user->recipient, 404);
        $recipient = $user->recipient;
        $logs = DistributionLog::query()
            ->where('recipient_id', $recipient->id)
            ->with(['surplusReport.partner', 'officer'])
            ->latest('distributed_at');

        return view('dashboard.recipient', [
            'user' => $user,
            'recipient' => $recipient,
            'totalDistributions' => (clone $logs)->count(),
            'confirmedDistributions' => (clone $logs)->where('confirmation_required', true)->whereNotNull('received_confirmed_at')->count(),
            'pendingConfirmations' => (clone $logs)->where('confirmation_required', true)->whereNull('received_confirmed_at')->count(),
            'recentDistributions' => (clone $logs)->limit(8)->get(),
        ]);
    }
}
