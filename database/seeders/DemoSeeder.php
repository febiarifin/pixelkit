<?php

namespace Database\Seeders;

use App\Models\Menu;
use App\Models\MenuTable;
use App\Models\Role;
use App\Models\SitePage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class DemoSeeder extends Seeder
{
    /** Insertion order and registration dates match the user list in the README. */
    private const USERS = [
        'Dara Putri' => 'Admin',
        'Rama Saputra' => 'Kontributor',
        'Sinta Laras' => 'Editor',
        'Aditya Wijaya' => 'Member',
        'Nina Rahma' => 'Member',
        'Arif Wibowo' => 'Kontributor',
        'Aulia Kartika' => 'Editor',
        'Raka Pratama' => 'Member',
        'Intan Permata' => 'Member',
        'Bima Santoso' => 'Kontributor',
        'Anisa Utami' => 'Member',
        'Nanda Putra' => 'Editor',
        'Reza Aditya' => 'Member',
        'Maya Kirana' => 'Editor',
        'Dimas Arya' => 'Kontributor',
        'Rani Maharani' => 'Member',
        'Fajar Hidayat' => 'Editor',
        'Laras Ayu' => 'Member',
    ];

    private const COURSES = [
        ['Desain Antarmuka', 'Desain', 'Pemula', '4 jam', 'Sinta Laras', 'Terbit',
            'Pelajari tata letak, warna, dan tipografi sambil merancang halaman aplikasi pertamamu.'],
        ['Laravel untuk Web', 'Teknologi', 'Menengah', '6 jam', 'Arif Wibowo', 'Terbit',
            'Bangun aplikasi web dengan autentikasi, relasi data, dan pengaturan hak akses.'],
        ['Strategi Konten', 'Bisnis', 'Pemula', '3 jam', 'Aulia Kartika', 'Terbit',
            'Kenali audiens, pilih kanal yang tepat, lalu susun kalender konten selama satu bulan.'],
        ['Fotografi Produk', 'Fotografi', 'Pemula', '2 jam', 'Intan Permata', 'Terbit',
            'Atur cahaya dan komposisi untuk menghasilkan foto katalog yang menarik.'],
        ['Ilustrasi Digital', 'Ilustrasi', 'Menengah', '5 jam', 'Sinta Laras', 'Draf',
            'Kembangkan karakter dari sketsa awal hingga ilustrasi penuh warna.'],
        ['Riset Pengguna', 'Desain', 'Menengah', '4 jam', 'Arif Wibowo', 'Terbit',
            'Rencanakan wawancara dan ubah temuan riset menjadi keputusan desain.'],
        ['Analisis Data', 'Teknologi', 'Lanjutan', '8 jam', 'Aulia Kartika', 'Terbit',
            'Pelajari pola perilaku pengguna melalui analisis data.'],
        ['Identitas Visual', 'Desain', 'Pemula', '3 jam', 'Intan Permata', 'Draf',
            'Buat sistem visual untuk merek pertamamu.'],
    ];

    public function run(): void
    {
        if (User::where('email', 'dara.putri@example.test')->where('role_id', Role::ADMIN)->exists()
            && SitePage::where('slug', 'katalog-kelas')->exists()) {
            $this->command?->info('Demo PixelKit sudah tersedia. Data dan kata sandi tetap dipertahankan.');

            return;
        }

        if (User::query()->exists() || Menu::whereNull('system_key')->exists() || SitePage::query()->exists()
            || Role::whereNotIn('id', [Role::ADMIN, Role::MEMBER])->exists()) {
            throw new RuntimeException('Database sudah berisi data. Untuk membuat demo persis seperti README, gunakan database terpisah yang baru dimigrasikan.');
        }

        foreach (['categories', 'courses', 'posts'] as $table) {
            MenuTable::ensureAvailable($table);
        }

        $credentials = DB::transaction(function (): array {
            [$categories, $courses, $articles] = $this->menus();
            $roles = $this->roles($categories, $courses, $articles);
            [$teachers, $logins] = $this->users($roles);
            $this->courses($categories, $courses, $teachers);
            $this->pages($courses);

            return $logins;
        });

        $this->command?->info('Demo PixelKit berhasil dibuat. Simpan kata sandi berikut, karena hanya ditampilkan satu kali.');
        $this->command?->table(['Role', 'Email', 'Kata sandi'], $credentials);
    }

    /** @return array{Menu, Menu, Menu} */
    private function menus(): array
    {
        $categories = $this->menu('Kategori', 'kategori', 'tags', 30, 'categories', [
            $this->column('title', 'Nama kategori', 'name'),
            $this->column('description', 'Deskripsi', 'description', 'textarea', ['required' => false]),
        ]);
        $owner = $this->column('field_owner', 'Pengajar', 'user_id', 'relation', [
            'source_menu_id' => Menu::catalog()->get('users')->id, 'assign_creator' => true,
        ]);
        $status = $this->column('field_state', 'Status', 'status', 'select', ['options' => ['Terbit', 'Draf']]);

        $courses = $this->menu('Kelas', 'kelas', 'graduation-cap', 20, 'courses', [
            $this->column('title', 'Nama kelas', 'name'),
            $this->column('field_category', 'Kategori', 'category_id', 'relation', ['source_menu_id' => $categories->id]),
            $this->column('field_level', 'Level', 'level', 'select', ['options' => ['Pemula', 'Menengah', 'Lanjutan']]),
            $this->column('field_length', 'Durasi', 'duration'),
            $owner, $status,
            $this->column('description', 'Ringkasan', 'summary', 'textarea', ['visible' => false]),
            $this->column('field_notes', 'Catatan internal', 'notes', 'editor', ['required' => false, 'visible' => false]),
            $this->column('field_photo', 'Gambar kelas', 'images', 'file', [
                'required' => false, 'visible' => false, 'file_multiple' => true,
                'file_extensions' => ['jpg', 'png', 'webp'], 'file_max_mb' => 2,
            ]),
        ]);

        $articles = $this->menu('Artikel', 'artikel', 'file-lines', 40, 'posts', [
            $this->column('title', 'Judul', 'title'),
            $this->column('description', 'Isi artikel', 'content', 'editor'),
            ['label' => 'Penulis'] + $owner,
            $status,
        ]);

        return [$categories, $courses, $articles];
    }

    private function menu(string $name, string $slug, string $icon, int $order, string $table, array $columns): Menu
    {
        return Menu::create([
            'name' => $name, 'slug' => $slug, 'section' => 'workspace', 'icon' => $icon,
            'sort_order' => $order, 'is_active' => true, 'per_page' => 10, 'table_order' => 'oldest',
            'table_name' => $table, 'table_columns' => $columns,
        ]);
    }

    private function column(string $key, string $label, string $name, string $type = 'text', array $settings = []): array
    {
        return $settings + [
            'key' => $key, 'label' => $label, 'column_name' => $name, 'type' => $type,
            'required' => true, 'visible' => true, 'options' => [],
        ];
    }

    /** @return array<string, int> */
    private function roles(Menu $categories, Menu $courses, Menu $articles): array
    {
        $member = Role::findOrFail(Role::MEMBER);
        $editor = Role::create(['name' => 'Editor', 'description' => 'Mengelola kelas dan menyunting artikel.', 'permissions' => Role::DEFAULT_PERMISSIONS]);
        $author = Role::create(['name' => 'Kontributor', 'description' => 'Menulis dan memperbarui konten sendiri.', 'permissions' => Role::DEFAULT_PERMISSIONS]);

        $member->setMenuAccess($courses, ['view', 'create', 'edit'], ['edit' => 'own']);
        $member->setMenuAccess($categories, ['view']);
        $member->setMenuAccess($articles, ['view']);

        $editor->setMenuAccess($courses, $courses->actions());
        $editor->setMenuAccess($categories, ['view', 'create', 'edit']);
        $editor->setMenuAccess($articles, $articles->actions());
        $editor->setMenuAccess(Menu::catalog()->get('pages'), ['view', 'create', 'edit']);

        $own = array_fill_keys(Role::SCOPED_ACTIONS, 'own');
        $author->setMenuAccess($courses, $courses->actions(), $own);
        $author->setMenuAccess($categories, ['view']);
        $author->setMenuAccess($articles, $articles->actions(), $own);

        foreach ([$member, $editor, $author] as $role) {
            $role->setColumnAccess($courses, ['field_owner' => 'view', 'field_state' => 'view', 'field_notes' => 'hidden']);
            $role->save();
        }

        return ['Admin' => Role::ADMIN, 'Member' => $member->id, 'Editor' => $editor->id, 'Kontributor' => $author->id];
    }

    /** @return array{array<string, int>, array<string, array{string, string, string}>} */
    private function users(array $roles): array
    {
        $joined = CarbonImmutable::parse('2026-11-22 12:00:00');
        $ids = $logins = [];
        foreach (self::USERS as $name => $role) {
            $email = Str::slug($name, '.').'@example.test';
            $password = Str::random(24);
            $user = new User(compact('name', 'email', 'password'));
            $user->role_id = $roles[$role];
            $user->created_at = $user->updated_at = $joined;
            $user->save();
            $ids[$name] = $user->id;
            $logins[$role] ??= [$role, $email, $password];
            $joined = $joined->addDay();
        }

        return [$ids, $logins];
    }

    private function courses(Menu $categories, Menu $courses, array $teachers): void
    {
        $categoryIds = [];
        foreach (self::COURSES as [$title, $category, $level, $duration, $teacher, $status, $summary]) {
            if (! isset($categoryIds[$category])) {
                $item = $categories->items()->make();
                $item->forceFill($categories->toDatabaseValues(['title' => $category]))->save();
                $categoryIds[$category] = $item->id;
            }

            $courses->items()->make()->forceFill($courses->toDatabaseValues([
                'title' => $title, 'field_category' => $categoryIds[$category], 'field_level' => $level,
                'field_length' => $duration, 'field_owner' => $teachers[$teacher],
                'field_state' => $status, 'description' => $summary,
            ]))->save();
        }
    }

    private function pages(Menu $courses): void
    {
        $appearance = ['theme' => 'soft', 'align' => 'center', 'width' => 'wide'];
        SitePage::create([
            'title' => 'Katalog kelas', 'slug' => 'katalog-kelas',
            'summary' => 'Pilih kelas desain, teknologi, dan bisnis sesuai minatmu.',
            'audience' => 'public', 'published' => true, 'show_nav' => true,
            'appearance' => $appearance + [
                'meta_title' => 'Katalog kelas pilihan',
                'meta_description' => 'Temukan kelas desain, teknologi, dan bisnis di PixelKit.',
            ],
            'blocks' => [[
                'type' => 'data', 'heading' => 'Kelas pilihan', 'menu_id' => $courses->id,
                'fields' => ['title', 'description', 'field_level', 'field_length'],
                'order' => 'oldest', 'layout' => 'cards', 'limit' => 3, 'ids' => [],
                'options' => [
                    'search' => true, 'paginate' => true, 'columns' => 3, 'gap' => 'regular', 'image' => 'auto', 'align' => 'left',
                    'filters' => [['field' => 'field_state', 'operator' => '=', 'value' => 'Terbit', 'type' => 'select']],
                    'detail_by' => 'id', 'details' => ['title', 'description', 'field_category', 'field_level', 'field_length'],
                    'detail_label' => 'Lihat kelas',
                ],
            ]],
        ]);

        foreach ([
            ['Tentang kami', 'tentang-kami', 'public', true],
            ['Panduan belajar', 'panduan-belajar', 'members', true],
            ['Program beasiswa', 'program-beasiswa', 'public', false],
        ] as [$title, $slug, $audience, $published]) {
            SitePage::create([
                'title' => $title, 'slug' => $slug, 'audience' => $audience, 'published' => $published,
                'show_nav' => false, 'appearance' => $appearance,
                'blocks' => [['type' => 'text', 'heading' => 'Informasi', 'body' => '<p>Temukan informasi seputar program belajar.</p>']],
            ]);
        }
    }
}
