<?php

namespace App\Http\Controllers;

use App\Support\Audit;
use Illuminate\Http\Request;

class SessionSecurityController extends Controller
{
    public function claimTab(Request $request, string $guard)
    {
        abort_unless(in_array($guard, ['admin', 'officer', 'user'], true), 404);
        abort_unless(auth($guard)->check() && $request->session()->get('2fa.verified.'.$guard), 403);

        $data = $request->validate(['tab_id' => ['required', 'uuid']]);
        $key = 'security.active_tab.'.$guard;
        $previous = $request->session()->get($key);
        $request->session()->put($key, $data['tab_id']);
        $request->session()->put('security.last_activity.'.$guard, now()->timestamp);

        if (!is_string($previous) || !hash_equals($previous, $data['tab_id'])) {
            Audit::record($request, $guard, 'active_tab_claimed', [], (int) auth($guard)->id());
        }

        return response()->json(['ok' => true, 'tab_id' => $data['tab_id']]);
    }
}
