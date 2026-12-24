@use('App\Models\MenuEditor')
@use('App\Models\PageSharing')
@use('Illuminate\Support\Str')
@php
    $headline = $page->title;
    $seoTitle = $page->appearance['meta_title'] ?? $headline;
    $description = $page->appearance['meta_description'] ?? $page->summary;
    $canonical = $settings->landing_enabled && $settings->homepage_id === $page->id ? route('home') : $page->url();
    if ($detail) {
        $entry = $detail['items']->first();
        $headline = (isset($detail['columns']['title']) ? $entry->columnValue('title') : null) ?: ($detail['heading'] ?? $page->title);
        $seoTitle = $headline.' · '.$seoTitle;
        $canonical = $page->detailUrl($detail['options'],$detail['records'][$entry->id]);
        if (isset($detail['columns']['description']) && in_array($detail['columns']['description']['type'], ['text','textarea','editor'],true)) {
            $snippet = Str::squish(html_entity_decode(strip_tags($entry->columnValue('description') ?? '')));
            $description = $snippet !== '' ? Str::limit($snippet,180) : $description;
        }
    }
    $share = ['url'=>$canonical,'type'=>$detail ? 'article' : 'website','image'=>PageSharing::coverUrl($page)];
@endphp
<x-page :title="$seoTitle" :description="$description" :accent="$page->appearance['accent'] ?? null" :private="$preview || ! $page->isPublic()" :share="$share">
    @if ($preview)
        <div class="preview-bar"><i class="fa-solid fa-eye"></i> Pratinjau · {{ $page->isPublic() ? 'Tampilan publik' : 'Sesuai izin akun Anda' }} · {{ request()->routeIs('admin.pages.draft') ? 'Versi tersimpan' : 'Belum disimpan' }}</div>
    @endif
    <x-site-nav :settings="$settings" />
    <main class="generated theme-{{ $page->appearance['theme'] }} width-{{ $page->appearance['width'] }}">
        <header class="page-hero align-{{ $page->appearance['align'] }}">
            <div class="wrap">
                @if ($detail)
                    <a class="back-to-list" href="{{ url()->query($base,$state) }}#bagian-{{ $detail['index'] }}"><i class="fa-solid fa-arrow-left"></i>{{ $page->title }}</a>
                @else
                    <span aria-hidden="true"></span>
                @endif
                <h1>{{ $headline }}</h1>
                @if (! $detail && $page->summary)<p>{{ $page->summary }}</p>@endif
                @if (! $detail && !empty($page->appearance['url']) && !empty($page->appearance['button']))
                    <a class="btn primary large" href="{{ $page->appearance['url'] }}">{{ $page->appearance['button'] }} <i class="fa-solid fa-arrow-right"></i></a>
                @endif
            </div>
        </header>
        <div class="page-sections wrap">
            @if ($detail)
                @include('pages.detail',['section'=>$detail,'index'=>$detail['index']])
            @else
                @forelse ($sections as $index=>$section)
                    <section id="bagian-{{ $index }}">
                        @if (!empty($section['heading']))<h2>{{ $section['heading'] }}</h2>@endif
                        @if ($section['type'] === 'text')
                            <div class="rich-text">{!! MenuEditor::clean($section['body']) !!}</div>
                        @else
                            @include('pages.data')
                        @endif
                    </section>
                @empty
                    <p>Belum ada konten yang dapat ditampilkan.</p>
                @endforelse
            @endif
        </div>
    </main>
    <x-site-footer :settings="$settings" />
    @include('menu-items.image-viewer')
</x-page>
