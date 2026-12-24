<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateSiteRequest;
use App\Models\MenuImage;
use App\Models\SitePage;
use App\Models\SiteSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class SiteSettingController extends Controller
{
    public function edit(): View
    {
        return view('settings', [
            'settings' => SiteSetting::current(),
            'pages' => SitePage::where('published', true)->where('audience', 'public')->orderBy('title')->get(['id', 'title']),
        ]);
    }

    public function update(UpdateSiteRequest $request): RedirectResponse
    {
        $created = $obsolete = [];
        try {
            DB::transaction(function () use ($request, &$created, &$obsolete): void {
                $settings = SiteSetting::query()->lockForUpdate()->findOrFail(1);
                $keys = ['registration_enabled', 'landing_enabled', 'homepage_id'];
                $preferences = array_replace($settings->preferences ?? [], $request->safe()->except([...$keys, 'logo', 'favicon', 'remove_logo', 'remove_favicon']));
                foreach (['logo', 'favicon'] as $key) {
                    if (! $request->hasFile($key) && ! $request->boolean('remove_'.$key)) {
                        continue;
                    }
                    if ($settings->option($key)) {
                        $obsolete[] = $settings->option($key);
                    }
                    unset($preferences[$key]);
                    if ($request->hasFile($key)) {
                        $path = $request->file($key)->store('site', 'local');
                        if (! $path) {
                            throw ValidationException::withMessages([$key => 'Gambar gagal disimpan.']);
                        }
                        $created[] = $preferences[$key] = $path;
                    }
                }
                $settings->update($request->safe()->only($keys) + ['preferences' => $preferences]);
            });
        } catch (Throwable $error) {
            Storage::disk('local')->delete($created);
            throw $error;
        }
        Storage::disk('local')->delete($obsolete);

        return back()->with('success', 'Pengaturan situs berhasil disimpan.');
    }

    public function asset(string $type): StreamedResponse
    {
        $path = SiteSetting::current()->option($type);
        abort_unless($path, 404);

        return MenuImage::response($path, basename($path));
    }
}
