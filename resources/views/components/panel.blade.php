@props(['title', 'subtitle' => '', 'section' => null])
@php($account = auth()->user())
<x-page :title="$title" class="panel" :private="true">
    <button type="button" class="shade" hidden data-shade aria-label="Tutup navigasi"></button>
    <aside class="sidebar" id="sidebar">
        <x-brand />
        <nav aria-label="Navigasi dashboard">
            @foreach ($account->visibleMenus()->groupBy('section') as $group => $links)
                <span class="section-label">{{ \App\Models\Menu::SECTIONS[$group] }}</span>
                @foreach ($links as $link)
                    <a href="{{ $link->url() }}" @if ($link->isCurrent()) class="active" aria-current="page" @endif>
                        <i class="fa-solid fa-{{ $link->icon }}" aria-hidden="true"></i>{{ $link->name }}
                    </a>
                @endforeach
            @endforeach
        </nav>
        <form action="{{ route('logout') }}" method="POST" class="mt-auto border-t border-line pt-4">
            @csrf
            <button class="danger" type="submit"><i class="fa-solid fa-arrow-right-from-bracket"></i>Keluar</button>
        </form>
    </aside>
    <header class="panel-header">
        <div class="flex items-center gap-3">
            <button type="button" class="icon-btn lg:hidden!" aria-controls="sidebar" aria-expanded="false" aria-label="Buka navigasi" data-menu><i class="fa-solid fa-bars"></i></button>
            <span class="hidden sm:inline text-muted">Panel {{ $account->role->name }}</span>
            <i class="hidden! sm:inline-block! fa-solid fa-angle-right text-xs text-slate-400"></i>
            <span>{{ $section ?? $title }}</span>
        </div>
        <a @can('view-profile') href="{{ route('profile') }}" aria-label="Profil saya" @endcan class="person">
            <x-avatar :user="$account" />
            <div class="hidden sm:block"><b>{{ $account->name }}</b><small>{{ $account->role->name }}</small></div>
        </a>
    </header>
    <main class="panel-content">
        <div class="mb-7 flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1>{{ $title }}</h1>
                @if ($subtitle)<p class="mt-1.5">{{ $subtitle }}</p>@endif
            </div>
            {{ $actions ?? '' }}
        </div>
        <x-alerts />
        {{ $slot }}
    </main>
</x-page>
