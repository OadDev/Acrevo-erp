<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LoginActivity;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LoginActivityController extends Controller
{
    public function index(Request $request): View
    {
        $activities = $this->filtered($request)->paginate(25)->withQueryString();
        $users = User::orderBy('name')->get(['id', 'name']);

        return view('admin.login-activities.index', compact('activities', 'users'));
    }

    private function filtered(Request $request)
    {
        return LoginActivity::query()
            ->with('user')
            ->when($request->get('user_id'), fn ($q, $v) => $q->where('user_id', $v))
            ->when($request->get('from'), fn ($q, $v) => $q->whereDate('login_at', '>=', $v))
            ->when($request->get('to'), fn ($q, $v) => $q->whereDate('login_at', '<=', $v))
            ->latest('login_at');
    }
}
