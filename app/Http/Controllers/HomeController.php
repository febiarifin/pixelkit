<?php

namespace App\Http\Controllers;

use App\Models\PageContent;
use App\Models\SitePage;
use App\Models\SiteSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        $settings = SiteSetting::current();

        if (! $settings->landing_enabled) {
            return redirect($request->user()?->panelUrl() ?? route('login'));
        }

        if ($settings->homepage_id) {
            $page = SitePage::where('published', true)->where('audience', 'public')->find($settings->homepage_id);
            if ($page) {
                return view('pages.show', PageContent::forPage($page));
            }
        }

        return view('welcome', compact('settings'));
    }
}
