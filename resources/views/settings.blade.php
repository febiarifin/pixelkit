@php
    $editable = auth()->user()->can('edit-settings');
    $setting = fn ($key, $default = '') => is_scalar($value = old($key,$settings->option($key,$default))) ? $value : '';
@endphp
<x-panel title="Pengaturan situs" :subtitle="$editable ? 'Sesuaikan identitas, beranda, dan akses pengunjung.' : 'Anda memiliki akses baca saja.'">
    <x-slot:actions><a href="{{ route('home') }}" target="_blank" rel="noopener" class="btn"><i class="fa-solid fa-arrow-up-right-from-square"></i>Lihat situs</a></x-slot:actions>
    <form class="menu-editor configuration" enctype="multipart/form-data" method="POST" action="{{ route('admin.settings.update') }}">
        @csrf
        @method('PUT')
        <nav class="config-links" aria-label="Bagian pengaturan">
            <a href="#identitas">Identitas</a><a href="#akses-situs">Akses</a><a href="#beranda">Beranda</a><a href="#kontak">Kontak & footer</a><a href="#seo">SEO</a>
        </nav>
        <fieldset class="form-stack min-w-0" @disabled(! $editable)>
            <section id="identitas" class="card config-box">
                <h2><i class="fa-solid fa-palette"></i>Identitas situs</h2>
                <div class="config-grid">
                    <label class="field">Nama situs<input name="site_name" maxlength="48" placeholder="{{ config('app.name') }}" value="{{ $setting('site_name') }}"></label>
                    <label class="field">Tagline<input name="tagline" maxlength="90" placeholder="Laravel Starter Kit" value="{{ $setting('tagline') }}"></label>
                    @foreach (['logo'=>['Logo','2 MB','3000'], 'favicon'=>['Favicon','512 KB','1024']] as $key=>[$label,$size,$pixels])
                        <div class="field">
                            <label for="{{ $key }}">{{ $label }}</label>
                            <div class="asset-field">
                                <img width="44" height="44" src="{{ $settings->assetUrl($key) }}" alt="{{ $label }} saat ini">
                                <input id="{{ $key }}" name="{{ $key }}" type="file" accept="image/jpeg,image/png,image/webp">
                            </div>
                            <small>JPG, PNG, WebP · Maks. {{ $size }}, {{ $pixels }} × {{ $pixels }} piksel.</small>
                            @if ($settings->option($key))
                                <label class="choice"><input type="checkbox" name="remove_{{ $key }}" value="1">Gunakan {{ strtolower($label) }} bawaan</label>
                            @endif
                        </div>
                    @endforeach
                </div>
                <label class="field">Warna utama
                    <span class="flex items-center gap-3">
                        <input class="max-w-20" type="color" name="accent" value="{{ $setting('accent','#345bfa') }}" data-accent>
                        <output class="font-mono text-sm" data-accent-output>{{ $setting('accent','#345bfa') }}</output>
                        <small>Pilih warna yang kontras dengan latar putih.</small>
                    </span>
                </label>
            </section>
            <section id="akses-situs" class="card">
                @foreach ([
                    ['registration_enabled', 'user-plus', 'Pendaftaran akun', 'Izinkan pengunjung membuat akun baru dengan role Member.'],
                    ['landing_enabled', 'globe', 'Landing page', 'Jika dinonaktifkan, beranda mengarahkan tamu ke halaman masuk dan pengguna ke panel. Halaman yang diterbitkan tetap dapat dibuka melalui tautan.'],
                ] as [$key, $icon, $label, $description])
                    <label class="setting-row" for="{{ $key }}">
                        <span class="tile blue hidden! sm:inline-flex!"><i class="fa-solid fa-{{ $icon }}"></i></span>
                        <span class="grow"><b>{{ $label }}</b><small>{{ $description }}</small></span>
                        <input type="hidden" name="{{ $key }}" value="0">
                        <input id="{{ $key }}" type="checkbox" role="switch" class="switch" name="{{ $key }}" value="1" @checked(old($key, $settings->$key)) @disabled(! $editable)>
                    </label>
                @endforeach
            </section>
            <section id="beranda" class="card config-box">
                <h2><i class="fa-solid fa-house"></i>Beranda</h2>
                <label class="field">Halaman utama
                    <select name="homepage_id">
                        <option value="">Landing page bawaan</option>
                        @foreach ($pages as $page)
                            <option value="{{ $page->id }}" @selected(old('homepage_id',$settings->homepage_id)==$page->id)>{{ $page->title }}</option>
                        @endforeach
                    </select>
                </label>
                <p class="text-sm">Pilihan di atas mencakup halaman publik yang sudah terbit.
                    @can('view-pages')<a class="link" href="{{ route('admin.pages.index') }}">Kelola halaman</a>@endcan
                </p>
                <details class="config-details" @if (! $settings->homepage_id) open @endif>
                    <summary>Konten landing page bawaan <i class="fa-solid fa-chevron-down"></i></summary>
                    <div class="form-stack pt-5">
                        <label class="field">Judul utama<input name="hero_title" maxlength="120" placeholder="Bangun aplikasi lebih cepat." value="{{ $setting('hero_title') }}"></label>
                        <label class="field">Deskripsi<textarea name="hero_description" maxlength="500" rows="3" placeholder="Perkenalkan layanan atau produk Anda.">{{ $setting('hero_description') }}</textarea></label>
                        <label class="field">Teks tombol untuk tamu<input name="hero_button" maxlength="42" placeholder="Mulai sekarang" value="{{ $setting('hero_button') }}"></label>
                        @foreach (['show_features'=>'Tampilkan fitur bawaan','show_faq'=>'Tampilkan pertanyaan umum'] as $key=>$label)
                            <input type="hidden" name="{{ $key }}" value="0">
                            <label class="choice"><input type="checkbox" name="{{ $key }}" value="1" @checked($setting($key,true))>{{ $label }}</label>
                        @endforeach
                    </div>
                </details>
            </section>
            <section id="kontak" class="card config-box">
                <h2><i class="fa-solid fa-address-book"></i>Kontak & footer</h2>
                <p class="text-sm">Informasi ini tampil di bagian bawah beranda dan halaman yang Anda buat. Kosongkan kontak yang ingin disembunyikan.</p>
                <div class="config-grid">
                    @foreach ([
                        ['contact_email','Email kontak','email','halo@contoh.id',160], ['phone','Telepon','tel','+62 812 3456 7890',30],
                        ['address','Alamat','text','Alamat kantor',200], ['footer','Teks footer','text','© '.now()->year.' '.$settings->name(),160],
                        ['instagram','Instagram','url','https://instagram.com/...',255], ['facebook','Facebook','url','https://facebook.com/...',255],
                        ['youtube','YouTube','url','https://youtube.com/...',255]
                    ] as [$key,$label,$type,$placeholder,$length])
                        <label class="field">{{ $label }}<input type="{{ $type }}" name="{{ $key }}" maxlength="{{ $length }}" placeholder="{{ $placeholder }}" value="{{ $setting($key) }}"></label>
                    @endforeach
                </div>
            </section>
            <section id="seo" class="card config-box">
                <h2><i class="fa-solid fa-magnifying-glass"></i>Mesin pencari</h2>
                <label class="field">Deskripsi situs<textarea name="meta_description" maxlength="200" rows="3" placeholder="Ringkasan situs untuk hasil pencarian">{{ $setting('meta_description') }}</textarea></label>
                <input type="hidden" name="allow_index" value="0">
                <label class="choice"><input type="checkbox" name="allow_index" value="1" @checked($setting('allow_index',true))>Izinkan mesin pencari mengindeks halaman publik</label>
                <small>Jika dimatikan, situs meminta mesin pencari melewati halaman. Akses pengunjung tetap sama.</small>
            </section>
        </fieldset>
        @if ($editable)
            <div class="card form-actions"><button class="btn primary" type="submit"><i class="fa-solid fa-check"></i>Simpan perubahan</button></div>
        @endif
    </form>
</x-panel>
