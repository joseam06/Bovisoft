<?php

namespace App\Http\Controllers;

use App\Enums\AccountRole;
use App\Services\AccountRoleSelection;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AccountRoleController extends Controller
{
    public function show(Request $request)
    {
        if ($request->user()->account_role !== null) return redirect('/dashboard');
        return response()->view('auth.account-role')->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request, AccountRoleSelection $selection)
    {
        $data = $request->validate(['account_role' => ['required', Rule::enum(AccountRole::class)], 'user_id' => 'prohibited']);
        $selection->complete($request->user(), AccountRole::from($data['account_role']));
        return redirect('/dashboard')->header('Cache-Control', 'no-store, private');
    }
}
