<x-panel title="Dashboard" subtitle="Ringkasan akun Anda">
    <section class="card flex flex-wrap gap-6 items-center justify-between p-7">
        <div class="person">
            <x-avatar :user="auth()->user()" />
            <div><h2>Halo, {{ auth()->user()->name }}!</h2><p>Anda masuk sebagai {{ auth()->user()->role->name }}.</p></div>
        </div>
        @can('view-profile')
            <a href="{{ route('profile') }}" class="btn primary">Profil saya <i class="fa-solid fa-arrow-right"></i></a>
        @endcan
    </section>
    @php($shortcuts = auth()->user()->visibleMenus()->forget(['dashboard', 'profile']))
    @if ($shortcuts->isNotEmpty())
        <h2 class="mt-8 mb-4">Menu yang dapat Anda lihat</h2>
        <div class="flex flex-wrap gap-3">
            @foreach ($shortcuts as $shortcut)
                <a class="btn" href="{{ $shortcut->url() }}"><i class="fa-solid fa-{{ $shortcut->icon }}"></i>{{ $shortcut->name }}</a>
            @endforeach
        </div>
    @endif
</x-panel>
