<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditSecurityLog;
use Illuminate\Http\Request;

class ActivityLogController extends Controller
{
    public function index(Request $request)
    {
        $query = AuditSecurityLog::query()->latest('created_at');
        if ($request->filled('guard')) $query->where('guard_name', $request->string('guard'));
        if ($request->filled('action')) $query->where('action', 'like', '%'.$request->string('action').'%');
        if ($request->filled('ip')) $query->where('ip_address', 'like', '%'.$request->string('ip').'%');
        return view('admin.activity-logs.index', ['logs' => $query->paginate(30)->withQueryString()]);
    }
}
