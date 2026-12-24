<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function noAccess(Request $request): View|RedirectResponse
    {
        $url = $request->user()->panelUrl();

        return $url === route('no-access') ? view('no-access') : redirect($url);
    }

    public function __invoke(Request $request): View
    {
        if (! $request->user()->isAdmin()) {
            return view('member');
        }

        return view('dashboard', [
            'totalUsers' => User::count(),
            'totalRoles' => Role::count(),
            'totalAdmins' => User::where('role_id', Role::ADMIN)->count(),
            'recentUsers' => User::with('role')->latest('id')->limit(5)->get(),
            'settings' => SiteSetting::current(),
        ]);
    }
}
