@props(['settings','landing'=>false])
@use('App\Models\SitePage')
@php
    $links = SitePage::where('published',true)->where('show_nav',true)
        ->when(! auth()->check(),fn ($query) => $query->where('audience','public'))
        ->when($settings->landing_enabled && $settings->homepage_id,fn ($query) => $query->where('id','!=',$settings->homepage_id))
        ->orderBy('title')->get(['title','slug']);
@endphp
<header class="site-header">
    <div class="wrap flex items-center justify-between gap-4">
        <x-brand />
        <nav aria-label="Navigasi utama" class="main-nav" id="site-nav">
            @if ($landing)
                <a href="#beranda" aria-current="location">Beranda</a>
                @if ($settings->option('show_features', true))<a href="#fitur">Fitur</a>@endif
                @if ($settings->option('show_faq', true))<a href="#faq">FAQ</a>@endif
            @elseif ($settings->landing_enabled)
                <a href="{{ route('home') }}">Beranda</a>
            @endif
            @foreach ($links as $link)
                <a href="{{ $link->url() }}" @if (request()->is('p/'.$link->slug)) aria-current="page" @endif>{{ $link->title }}</a>
            @endforeach
        </nav>
        <div class="flex items-center gap-3 sm:gap-6">
            @auth
                <a href="{{ auth()->user()->panelUrl() }}" class="btn primary">{{ auth()->user()->can('view-dashboard') ? 'Dashboard' : 'Buka panel' }} <i class="fa-solid fa-arrow-right"></i></a>
            @else
                <a href="{{ route('login') }}" class="{{ $settings->registration_enabled ? 'nav-login' : 'btn primary' }}">Masuk</a>
                @if ($settings->registration_enabled)
                    <a href="{{ route('register') }}" class="btn primary">Daftar <i class="fa-solid fa-arrow-right"></i></a>
                @endif
            @endauth
            <button class="icon-btn md:hidden!" type="button" data-menu aria-controls="site-nav" aria-expanded="false" aria-label="Menu navigasi"><i class="fa-solid fa-bars"></i></button>
        </div>
    </div>
</header>
