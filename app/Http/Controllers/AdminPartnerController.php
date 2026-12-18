<?php

namespace App\Http\Controllers;

use App\Models\Partner;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AdminPartnerController extends Controller
{
    public function index()
    {
        return view('dashboard.partners', ['partners' => Partner::latest()->paginate(20)]);
    }

    public function updateStatus(Request $request, Partner $partner)
    {
        $data = $request->validate(['status' => ['required', 'in:pending,verified,suspended']]);
        $old = $partner->status;
        $partner->update(['status' => $data['status']]);
        Audit::record($request, 'admin', 'partner_status_changed', ['partner_id' => $partner->id, 'from' => $old, 'to' => $data['status']]);
        return back()->with('status', 'Status mitra berhasil diperbarui.');
    }
}
