<?php

namespace App\Http\Controllers;

use App\Http\Requests\SavePageRequest;
use App\Models\Menu;
use App\Models\MenuImage;
use App\Models\PageContent;
use App\Models\PageSharing;
use App\Models\SitePage;
use App\Models\SiteSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SitePageController extends Controller
{
    public function index(): View
    {
        return view('pages.index', [
            'pages' => SitePage::latest('updated_at')->orderByDesc('id')->paginate(15),
            'homepage' => SiteSetting::current()->homepage_id,
        ]);
    }

    public function create(): View
    {
        return $this->form(new SitePage);
    }

    public function rows(Request $request, Menu $menu): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->canAny(['create-pages', 'edit-pages']) && $menu->readableTitle($user), 403);
        $request->validate(['search' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'between:1,100000']]);
        $title = $menu->columnNames()['title'];
        $rows = $menu->visibleItems($user)->toBase()
            ->when($request->filled('search'), fn ($query) => $query->whereLike($title, '%'.$request->input('search').'%'))
            ->orderByDesc('id')->simplePaginate(20, ['id', $title.' as label']);

        return response()->json(['items' => $rows->items(), 'more' => $rows->hasMorePages()]);
    }

    public function edit(Request $request, SitePage $page): View
    {
        abort_unless($page->manageableBy($request->user()), 403);

        return $this->form($page);
    }

    private function form(SitePage $page): View
    {
        $actor = auth()->user();
        $sources = ['members' => (new PageContent($actor))->sources()];
        if ($actor->isAdmin()) {
            $sources['public'] = (new PageContent(null))->sources();
        }

        return view('pages.form', compact('page', 'sources'));
    }

    public function store(SavePageRequest $request): RedirectResponse
    {
        PageSharing::save(new SitePage, $request->pageAttributes(), $request->file('share_image'), false);

        return to_route('admin.pages.index')->with('success', 'Halaman berhasil dibuat.');
    }

    public function update(SavePageRequest $request, SitePage $page): RedirectResponse
    {
        PageSharing::save($page, $request->pageAttributes(), $request->file('share_image'), $request->boolean('remove_share_image'));
        if (! $page->published || ! $page->isPublic()) {
            SiteSetting::where('homepage_id', $page->id)->update(['homepage_id' => null]);
        }

        return to_route('admin.pages.index')->with('success', 'Perubahan halaman berhasil disimpan.');
    }

    public function destroy(Request $request, SitePage $page): RedirectResponse
    {
        abort_unless($page->manageableBy($request->user()), 403);
        $page->delete();
        if ($path = $page->appearance['cover'] ?? null) {
            Storage::disk('local')->delete($path);
        }

        return to_route('admin.pages.index')->with('success', 'Halaman berhasil dihapus.');
    }

    public function show(Request $request, SitePage $page): View|RedirectResponse
    {
        abort_unless($page->published, 404);
        if (! $page->isPublic() && ! $request->user()) {
            return redirect()->guest(route('login'));
        }

        return view('pages.show', PageContent::forPage($page));
    }

    public function draft(Request $request, SitePage $page): View
    {
        abort_unless($page->manageableBy($request->user()), 403);

        return view('pages.show', PageContent::forPage($page, route('admin.pages.draft', $page)));
    }

    public function preview(SavePageRequest $request, ?SitePage $page = null): View
    {
        $data = $request->pageAttributes();
        $token = (string) Str::uuid();
        Cache::put('page-preview:'.$token, [
            'actor' => $request->user()->id, 'page' => $page?->id, 'data' => $data,
        ], now()->addMinutes(15));

        return view('pages.show', PageContent::forPage(new SitePage($data), route('admin.pages.inspection', $token)));
    }

    public function inspection(Request $request, string $token): View
    {
        $preview = Cache::get('page-preview:'.$token);
        $actor = $request->user();
        abort_unless($preview && $preview['actor'] === $actor->id, 404);
        $page = new SitePage($preview['data']);
        abort_unless($page->manageableBy($actor), 403);
        if ($preview['page']) {
            $source = SitePage::findOrFail($preview['page']);
            abort_unless($actor->can('edit-pages') && $source->manageableBy($actor), 403);
        } else {
            abort_unless($actor->can('create-pages'), 403);
        }

        return view('pages.show', PageContent::forPage($page, route('admin.pages.inspection', $token)));
    }

    public function duplicate(Request $request, SitePage $page): RedirectResponse
    {
        abort_unless($page->manageableBy($request->user()), 403);
        $copy = PageSharing::duplicate($page);

        return to_route('admin.pages.index')->with('success', $copy->title.' berhasil dibuat sebagai draf.');
    }

    public function cover(Request $request, SitePage $page, string $version): StreamedResponse
    {
        $path = $page->appearance['cover'] ?? null;
        abort_unless($path && basename($path) === $version, 404);
        $actor = $request->user();
        abort_unless(($page->published && ($page->isPublic() || $actor))
            || ($actor?->can('view-pages') && $page->manageableBy($actor)), 404);

        return MenuImage::response($path, $version);
    }

    public function file(Request $request, SitePage $page, int $index, int $item, string $column, string $file): StreamedResponse
    {
        abort_unless($page->isPublic() && $page->published, 404);
        $block = $page->blocks[$index] ?? null;
        abort_unless(($block['type'] ?? null) === 'data', 404);
        $records = (new PageContent(null))->records($block);
        abort_unless($records, 404);
        $download = $request->routeIs('pages.download');
        [$path,$name] = $records->file($item, $column, $file, $download);
        if ($download) {
            $disk = Storage::disk('local');
            abort_unless($disk->exists($path), 404);

            return $disk->download($path, $name, [
                'Cache-Control' => 'private, no-store', 'Content-Type' => 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox",
            ]);
        }

        return MenuImage::response($path, $name, $request->boolean('thumb'));
    }
}
