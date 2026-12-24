<x-page :title="$settings->option('tagline','Laravel Starter Kit')" class="landing">
    <x-site-nav :settings="$settings" :landing="true" />
    <main>
        <section id="beranda" class="hero">
            <div class="wrap hero-inner">
                <div class="hero-copy">
                    <span class="eyebrow"><i class="fa-solid fa-rocket"></i> {{ $settings->option('tagline','Laravel Starter Kit') }}</span>
                    <h1>@if ($settings->option('hero_title')){{ $settings->option('hero_title') }}@else Bangun aplikasi<br><span>lebih cepat.</span>@endif</h1>
                    <p>{{ $settings->option('hero_description','Mulai proyek Laravel dengan autentikasi, manajemen pengguna, dan hak akses yang siap digunakan.') }}</p>
                    <div class="flex flex-wrap gap-3">
                        <a class="btn primary large" href="{{ auth()->user()?->panelUrl() ?? route($settings->registration_enabled ? 'register' : 'login') }}">
                            {{ auth()->check() ? 'Buka panel' : $settings->option('hero_button','Mulai sekarang') }} <i class="fa-solid fa-arrow-right"></i>
                        </a>
                        @if ($settings->option('show_features',true))<a class="btn large" href="#fitur">Lihat fitur <i class="fa-solid fa-arrow-down"></i></a>@endif
                    </div>
                    <div class="tech">
                        <span><i class="fa-brands fa-laravel"></i> Laravel 13</span>
                        <span><i class="fa-brands fa-php"></i> PHP 8.3+</span>
                        <span><svg viewBox="0 0 24 16" width="24" height="16" fill="currentColor" aria-hidden="true"><path d="M12 1q-4.8 0-6 4.7c1.2-1.6 2.6-2.2 4.2-1.8C11.9 4.4 13.1 7 16.5 7q4.8 0 6-4.8C21.3 3.8 20 4.4 18.3 4 16.6 3.6 15.4 1 12 1ZM6 8q-4.8 0-6 4.7c1.2-1.6 2.6-2.2 4.2-1.8 1.7.5 2.9 3.1 6.3 3.1q4.8 0 6-4.8C15.3 10.8 14 11.4 12.3 11 10.6 10.6 9.4 8 6 8Z"/></svg>Tailwind CSS</span>
                    </div>
                </div>
                <x-stack />
            </div>
        </section>
        @if ($settings->option('show_features',true))
        <section id="fitur" class="features">
            <div class="wrap">
                <h2>Fitur bawaan</h2>
                <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ([
                        ['fa-fingerprint', 'blue', 'Autentikasi', 'Masuk dan daftar dengan formulir yang sudah dilengkapi validasi.'],
                        ['fa-users', 'purple', 'Manajemen pengguna', 'Cari, tambah, dan perbarui akun pengguna dalam satu tempat.'],
                        ['fa-shield-halved', 'green', 'Role & hak akses', 'Tentukan menu yang dapat diakses oleh setiap role.'],
                        ['fa-sliders', 'orange', 'Pengaturan situs', 'Aktifkan atau matikan pendaftaran dan landing page dari panel admin.'],
                    ] as [$icon, $color, $name, $description])
                        <article class="card feature-card">
                            <span class="tile {{ $color }}"><i class="fa-solid {{ $icon }}"></i></span>
                            <h3>{{ $name }}</h3>
                            <p>{{ $description }}</p>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>
        @endif
        @if ($settings->option('show_faq',true))
        <section id="faq" class="faq wrap">
            <h2>Pertanyaan umum</h2>
            @foreach ([
                'Bagaimana cara memulai?' => $settings->registration_enabled
                    ? 'Pilih Daftar, isi nama, email, dan kata sandi. Setelah mendaftar, Anda akan langsung masuk ke panel.'
                    : 'Pendaftaran publik sedang ditutup. Hubungi admin untuk mendapatkan akun, lalu pilih Masuk.',
                'Apa role untuk pengguna baru?' => 'Setiap pengguna yang mendaftar sendiri mendapat role Member. Admin dapat mengubah role melalui menu Pengguna.',
                'Di mana saya bisa mengatur situs?' => 'Masuk sebagai admin, lalu buka Pengaturan situs di dashboard untuk mengatur pendaftaran dan tampilan landing page.',
            ] as $question => $answer)
                <details name="faq"><summary>{{ $question }} <i class="fa-solid fa-plus"></i></summary><p>{{ $answer }}</p></details>
            @endforeach
        </section>
        @endif
    </main>
    <x-site-footer :settings="$settings" />
</x-page>
