<x-panel title="Dashboard" :subtitle="'Selamat datang, '.auth()->user()->name.'. Berikut ringkasan situs Anda.'">
    <x-slot:actions>
        <a href="{{ route('admin.users.create') }}" class="btn primary"><i class="fa-solid fa-plus"></i>Tambah pengguna</a>
    </x-slot:actions>
    <div class="grid sm:grid-cols-3 gap-5 mb-6">
        @foreach ([
            ['Total pengguna', $totalUsers, 'users', 'blue', route('admin.users.index')],
            ['Total role', $totalRoles, 'layer-group', 'purple', route('admin.roles.index')],
            ['Administrator', $totalAdmins, 'user-shield', 'green', route('admin.users.index', ['role' => \App\Models\Role::ADMIN])],
        ] as [$label, $number, $icon, $color, $url])
            <a class="card metric" href="{{ $url }}">
                <span class="tile {{ $color }}"><i class="fa-solid fa-{{ $icon }}"></i></span>
                <div><p>{{ $label }}</p><strong>{{ $number }}</strong></div>
                <i class="fa-solid fa-angle-right ml-auto text-slate-400"></i>
            </a>
        @endforeach
    </div>
    <div class="grid xl:grid-cols-3 gap-6 items-start">
        <section class="card xl:col-span-2">
            <header class="card-header">
                <h2>Pengguna terbaru</h2>
                <a class="link" href="{{ route('admin.users.index') }}">Lihat semua <i class="fa-solid fa-arrow-right ml-1"></i></a>
            </header>
            @foreach ($recentUsers as $user)
                <a class="row-link" href="{{ route('admin.users.edit', $user) }}">
                    <div class="person"><x-avatar :user="$user" /><div><b>{{ $user->name }}</b><small>{{ $user->email }}</small></div></div>
                    <span class="pill blue">{{ $user->role->name }}</span>
                </a>
            @endforeach
        </section>
        <section class="card">
            <header class="card-header"><h2>Status situs</h2><i class="fa-solid fa-globe text-muted"></i></header>
            <div class="p-6 grid gap-5 text-sm font-semibold">
                @foreach (['Pendaftaran' => $settings->registration_enabled, 'Landing page' => $settings->landing_enabled] as $name => $active)
                    <div class="flex items-center justify-between gap-2">{{ $name }} <span class="pill {{ $active ? 'green' : 'grey' }}">{{ $active ? 'Aktif' : 'Nonaktif' }}</span></div>
                @endforeach
                <a href="{{ route('admin.settings.edit') }}" class="btn mt-2"><i class="fa-solid fa-sliders"></i>Pengaturan situs</a>
            </div>
        </section>
    </div>
</x-panel>
