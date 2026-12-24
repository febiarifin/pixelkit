<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\MenuFile;
use App\Models\MenuItem;
use App\Models\PageSharing;
use App\Models\Role;
use App\Models\SitePage;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PageGeneratorTest extends TestCase
{
    use RefreshDatabase;

    private function payload(Menu $menu): array
    {
        return [
            'title' => 'Katalog pilihan', 'slug' => 'katalog', 'summary' => 'Koleksi terbaru',
            'audience' => 'public', 'published' => 0, 'show_nav' => 1,
            'appearance' => ['theme' => 'dark', 'align' => 'center', 'width' => 'narrow', 'accent' => '#334477', 'button' => 'Baca lagi', 'url' => '/p/kontak'],
            'blocks' => [
                5 => ['type' => 'text', 'heading' => 'Pengantar', 'body' => '<b onclick="alert(1)">Selamat datang</b><script>evil()</script>'],
                2 => ['type' => 'data', 'heading' => 'Koleksi', 'menu_id' => $menu->id, 'fields' => ['title'], 'layout' => 'cards', 'order' => 'latest', 'limit' => 1],
            ],
        ];
    }

    public function test_admin_can_preview_create_publish_edit_and_delete_a_page(): void
    {
        $menu = Menu::factory()->create();
        MenuItem::factory()->for($menu)->create(['title' => 'Kamera lama']);
        MenuItem::factory()->for($menu)->create(['title' => 'Kamera baru', 'description' => 'Rahasia toko']);
        $this->actingAs(User::factory()->admin()->create());
        $this->get('/admin/pages')->assertOk()->assertSee('Buat halaman');
        $this->get('/admin/pages/create')->assertOk()->assertSee('Tambah teks')->assertSee('Tambah data menu')->assertSee('Pratinjau');
        $this->getJson('/admin/pages/data/'.$menu->id.'?search=baru')->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.label', 'Kamera baru');
        $input = $this->payload($menu);
        $this->post('/admin/pages/preview', $input)->assertOk()->assertSee('Belum disimpan')->assertSeeInOrder(['Pengantar', 'Kamera baru'])
            ->assertDontSee('Kamera lama')->assertDontSee('Rahasia toko')->assertDontSee('evil()')->assertDontSee('onclick');
        $this->assertDatabaseCount('site_pages', 0);
        $this->post('/admin/pages', $input)->assertRedirect('/admin/pages');
        $page = SitePage::sole();
        $this->assertSame('<b>Selamat datang</b>', $page->blocks[0]['body']);
        $this->get('/p/katalog')->assertNotFound();
        $this->get('/')->assertDontSee('Katalog pilihan');
        $url = '/admin/pages/'.$page->id;
        $this->get($url.'/preview')->assertOk()->assertSee('Kamera baru');
        $this->get($url.'/edit')->assertOk()->assertSee('Katalog pilihan');
        $input['published'] = 1;
        $input['blocks'][2]['layout'] = 'table';
        $input['blocks'][2]['ids'] = '1';
        $this->put($url.'/preview', $input)->assertOk()->assertSee('Kamera lama');
        $this->assertFalse($page->fresh()->published);
        $this->put($url, $input)->assertRedirect('/admin/pages');
        auth()->logout();
        $this->get('/')->assertOk()->assertSee('/p/katalog');
        $this->get('/p/katalog')->assertOk()->assertSee('Kamera lama')->assertDontSee('Kamera baru')
            ->assertSee('theme-dark')->assertSee('align-center')->assertSee('layout-table')->assertSee('/p/kontak')->assertSee('#334477');
        $columns = Menu::DEFAULT_COLUMNS;
        $columns[0]['column_name'] = 'nama_produk';
        $menu->update(['table_columns' => $columns]);
        $this->get('/p/katalog')->assertOk()->assertSee('Kamera lama');
        $menu->update(['is_active' => false]);
        $this->get('/p/katalog')->assertOk()->assertDontSee('Kamera lama');
        $this->actingAs(User::factory()->admin()->create())->delete($url)->assertRedirect('/admin/pages');
        $this->get('/p/katalog')->assertNotFound();
    }

    public function test_generator_enforces_roles_and_rejects_unknown_fields_and_unsafe_input(): void
    {
        $menu = Menu::factory()->create();
        $input = $this->payload($menu);
        $public = SitePage::factory()->create(['audience' => 'public']);
        $this->get('/admin/pages')->assertRedirect('/login');
        $user = User::factory()->create();
        $this->actingAs($user)->get('/admin/pages')->assertForbidden();
        $user->role->update(['permissions' => ['view-pages', 'create-pages', 'edit-pages', 'delete-pages']]);
        $this->get('/admin/pages/create')->assertOk()->assertDontSee('Publik, termasuk tamu');
        $this->post('/admin/pages', $input)->assertForbidden();
        $this->delete('/admin/pages/'.$public->id)->assertForbidden();
        $input['audience'] = 'members';
        $this->put('/admin/pages/'.$public->id, $input)->assertForbidden();
        $this->post('/admin/pages', $input)->assertSessionHasErrors('blocks.2.fields');
        $this->actingAs(User::factory()->admin()->create());
        $input['slug'] = '../profile';
        $input['appearance']['url'] = 'javascript:alert(1)';
        $input['appearance']['accent'] = '#fff; background:red';
        $input['blocks'][2]['ids'] = '1 OR 1=1';
        $input['blocks'][2]['limit'] = 500;
        $this->post('/admin/pages', $input)->assertSessionHasErrors(['slug', 'appearance.url', 'appearance.accent', 'blocks.2.ids', 'blocks.2.limit']);
        $input = $this->payload($menu);
        $input['blocks'][2]['fields'] = ['password'];
        $this->post('/admin/pages', $input)->assertSessionHasErrors('blocks.2.fields');
        $input['blocks'][2]['menu_id'] = Menu::catalog()['users']->id;
        $this->post('/admin/pages', $input)->assertSessionHasErrors('blocks.2.fields');
        $this->assertDatabaseCount('site_pages', 1);
    }

    public function test_private_page_and_row_picker_respect_ownership_and_hidden_columns(): void
    {
        $menu = Menu::factory()->create(['table_columns' => [...Menu::DEFAULT_COLUMNS,
            ['key' => 'field_owner', 'label' => 'Pemilik', 'column_name' => 'user_id', 'type' => 'relation', 'source_menu_id' => Menu::catalog()['users']->id, 'visible' => true, 'required' => false, 'options' => []],
        ]]);
        $member = User::factory()->create();
        $member->role->update(['permissions' => ['view-pages', 'create-pages', 'view-'.$menu->key()],
            'data_scopes' => [$menu->key() => ['view' => 'own']], 'column_access' => [$menu->key() => ['description' => 'hidden']]]);
        MenuItem::factory()->for($menu)->create(['field_owner' => $member->id, 'title' => 'Milik saya', 'description' => 'Harga rahasia']);
        MenuItem::factory()->for($menu)->create(['field_owner' => User::factory()->create()->id, 'title' => 'Milik orang lain']);
        $block = ['type' => 'data', 'menu_id' => $menu->id, 'fields' => ['title', 'description', 'field_owner'], 'order' => 'latest', 'limit' => 10, 'layout' => 'list'];
        $page = SitePage::factory()->create(['published' => true, 'blocks' => [$block]]);
        $this->get($page->url())->assertRedirect('/login');
        $this->actingAs($member)->get($page->url())->assertOk()->assertSee('Milik saya')->assertDontSee('Milik orang lain')->assertDontSee('Harga rahasia')->assertSee('noindex');
        $this->getJson('/admin/pages/data/'.$menu->id)->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.label', 'Milik saya');
        $this->actingAs(User::factory()->admin()->create())->get($page->url())->assertOk()->assertSee('Milik orang lain')->assertSee('Harga rahasia')->assertSee($member->name);
        $input = $this->payload($menu);
        foreach (['field_owner', 'description'] as $key) {
            $input['blocks'][2]['fields'] = [$key];
            $this->post('/admin/pages', $input)->assertSessionHasErrors('blocks.2.fields');
        }
        $page->update(['audience' => 'public']);
        $this->get($page->url())->assertOk()->assertDontSee('Harga rahasia')->assertDontSee($member->name);
    }

    public function test_public_image_requires_a_currently_selected_row_and_a_published_page(): void
    {
        Storage::fake('local');
        $menu = Menu::factory()->create(['table_columns' => [Menu::DEFAULT_COLUMNS[0],
            ['key' => 'field_photo', 'label' => 'Foto', 'type' => 'file', 'visible' => true, 'required' => false, 'options' => []],
        ]]);
        $entry = MenuFile::store($menu, 'field_photo', UploadedFile::fake()->image('tas.png'));
        $item = MenuItem::factory()->for($menu)->create(['field_photo' => $entry]);
        $block = ['type' => 'data', 'menu_id' => $menu->id, 'fields' => ['field_photo'], 'order' => 'latest', 'limit' => 1, 'layout' => 'cards'];
        $page = SitePage::factory()->create(['published' => true, 'audience' => 'public', 'blocks' => [$block]]);
        $image = route('pages.image', [$page->slug, 0, $item->id, 'field_photo', explode('/', $entry)[0]]);
        $this->get($page->url())->assertOk()->assertSee($image)->assertSee('data-image-preview');
        $this->get($image)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(str_replace('field_photo', 'title', $image))->assertNotFound();
        $page->update(['published' => false]);
        $this->get($image)->assertNotFound();
        $page->update(['published' => true]);
        MenuItem::factory()->for($menu)->create();
        $this->get($image)->assertNotFound();
    }

    public function test_editors_can_preview_edits_to_member_pages_only(): void
    {
        $actor = User::factory()->create();
        $actor->role->update(['permissions' => ['view-pages', 'edit-pages']]);
        $page = SitePage::factory()->create();
        $public = SitePage::factory()->create(['audience' => 'public']);
        $input = $page->only(['title', 'slug', 'summary', 'blocks', 'appearance', 'audience', 'published', 'show_nav']);
        $input['title'] = 'Judul pratinjau';
        $this->actingAs($actor);
        $this->put('/admin/pages/'.$page->id.'/preview', $input)->assertOk()->assertSee('Judul pratinjau');
        $this->assertNotSame($input['title'], $page->fresh()->title);
        $this->put('/admin/pages/'.$public->id.'/preview', $input)->assertForbidden();
        $this->put('/admin/pages/999999/preview', $input)->assertNotFound();
        $this->put('/admin/pages/'.$page->id, $input)->assertRedirect('/admin/pages');
        $this->assertSame($input['title'], $page->fresh()->title);
        $this->post('/admin/pages/preview', $input)->assertForbidden();
    }

    public function test_public_relation_labels_follow_changes_in_the_source_and_column_permissions(): void
    {
        $categories = Menu::factory()->create();
        $row = MenuItem::factory()->for($categories)->create(['title' => 'Elektronik']);
        $menu = Menu::factory()->create(['table_columns' => [Menu::DEFAULT_COLUMNS[0],
            ['key' => 'field_category', 'label' => 'Kategori', 'type' => 'relation', 'source_menu_id' => $categories->id, 'visible' => true, 'required' => false, 'options' => []],
        ]]);
        MenuItem::factory()->for($menu)->create(['title' => 'Radio', 'field_category' => $row->id]);
        $input = $this->payload($menu);
        $input['published'] = 1;
        $input['blocks'][2]['fields'] = ['field_category', 'title'];
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post('/admin/pages', $input)->assertSessionHasNoErrors();
        $page = SitePage::sole();
        $this->get('/admin/pages/'.$page->id.'/edit')->assertOk()
            ->assertSee('data-prefix="blocks[1]"', false)
            ->assertSee('data-chosen="[&quot;field_category&quot;,&quot;title&quot;]"', false)
            ->assertSee('name="blocks[0][body]"', false)
            ->assertSee('data-block-template="data"', false)
            ->assertSee('data-choose');
        $this->put('/admin/settings', ['homepage_id' => $page->id, 'registration_enabled' => 1, 'landing_enabled' => 1])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get('/')->assertOk()->assertSeeInOrder(['Elektronik', 'Radio']);
        $row->setAttribute($categories->columnNames()['title'], 'Audio');
        $row->save();
        $this->get($page->url())->assertSee('Audio')->assertDontSee('Elektronik');
        Role::findOrFail(Role::MEMBER)->update(['column_access' => [$categories->key() => ['title' => 'hidden']]]);
        $this->get('/')->assertOk()->assertSee('Radio')->assertDontSee('Audio');
        $input['published'] = 0;
        $input['blocks'][2]['fields'] = ['title'];
        $this->actingAs($admin)->put('/admin/pages/'.$page->id, $input)->assertSessionHasNoErrors();
        $this->get('/')->assertOk()->assertSee('Bangun aplikasi')->assertDontSee('Katalog pilihan');
        $this->assertNull(SiteSetting::current()->homepage_id);
    }

    public function test_search_pagination_and_slug_details_share_filters_and_selected_fields(): void
    {
        $menu = Menu::factory()->create(['table_columns' => [...Menu::DEFAULT_COLUMNS,
            ['key' => 'field_status', 'label' => 'Status', 'type' => 'text', 'visible' => true, 'required' => true, 'options' => []],
            ['key' => 'field_body', 'label' => 'Isi', 'type' => 'textarea', 'visible' => true, 'required' => true, 'options' => []],
        ]]);
        foreach (['Biru', 'Hijau', 'Rahasia'] as $title) {
            MenuItem::factory()->for($menu)->create(['title' => $title, 'description' => 'warna-'.strtolower($title),
                'field_status' => $title === 'Rahasia' ? 'draft' : 'published', 'field_body' => 'Catatan '.$title]);
        }
        $input = $this->payload($menu);
        $input['published'] = 1;
        $input['blocks'][2]['options'] = [
            'detail_by' => 'description', 'details' => ['title', 'field_body'], 'detail_label' => 'Baca artikel',
            'filters' => [['field' => 'field_status', 'operator' => '=', 'value' => 'published'], ['field' => null]],
            'search' => '1', 'paginate' => '1', 'gap' => 'airy', 'columns' => '3', 'align' => 'center', 'image' => 'large',
            'phone' => '628123456789', 'message' => 'Tanya {judul}', 'link' => '/pesan/{id}', 'link_label' => 'Pesan',
        ];
        $this->actingAs(User::factory()->admin()->create());
        $this->post('/admin/pages/preview', $input)->assertOk()->assertSee('Baca artikel')->assertSee('/admin/page-previews/');
        $this->post('/admin/pages', $input)->assertSessionHasNoErrors();
        $page = SitePage::sole();
        $this->get('/admin/pages/'.$page->id.'/edit')->assertOk()->assertSee('data-grip')->assertSee('data-selected="field_status"', false);
        auth()->logout();
        $this->get($page->url())->assertOk()->assertSee('Hijau')->assertDontSee('Biru')->assertDontSee('Rahasia')
            ->assertDontSee('Catatan Hijau')->assertSee('/p/katalog/warna-hijau')->assertSee('page_1=2')
            ->assertSee('wa.me/628123456789?text=Tanya%20Hijau')->assertSee('/pesan/2')->assertSee('spacing-airy')->assertSee('--card-columns: 3');
        $this->get($page->url().'?page_1=2')->assertOk()->assertSee('Biru')->assertDontSee('Hijau');
        $this->get($page->url().'?q_1=biru')->assertOk()->assertSee('Biru')->assertDontSee('Hijau');
        $this->get($page->url().'/warna-hijau')->assertOk()->assertSee('Catatan Hijau')->assertDontSee('Pengantar');
        $this->get($page->url().'/warna-rahasia')->assertNotFound();
        Role::findOrFail(Role::MEMBER)->update(['column_access' => [$menu->key() => ['field_status' => 'hidden']]]);
        $this->get($page->url().'/warna-hijau')->assertNotFound();
        $this->get($page->url())->assertOk()->assertDontSee('Hijau');
    }

    public function test_file_actions_and_id_details_cannot_escape_the_row_limit(): void
    {
        Storage::fake('local');
        $menu = Menu::factory()->create(['table_columns' => [Menu::DEFAULT_COLUMNS[0],
            ['key' => 'field_file', 'label' => 'Brosur', 'type' => 'file', 'visible' => true, 'required' => false, 'options' => []],
        ]]);
        $entry = MenuFile::store($menu, 'field_file', UploadedFile::fake()->create('brosur.pdf', 8));
        $row = MenuItem::factory()->for($menu)->create(['title' => 'Meja', 'field_file' => $entry]);
        $input = $this->payload($menu);
        $input['published'] = 1;
        $input['blocks'][2]['options'] = ['detail_by' => 'id', 'prefix' => 'produk', 'download' => 'field_file', 'download_label' => 'Unduh brosur'];
        $this->actingAs(User::factory()->admin()->create())->post('/admin/pages', $input)->assertSessionHasNoErrors();
        auth()->logout();
        $url = '/p/katalog/produk/'.$row->id;
        $download = route('pages.download', ['katalog', 1, $row->id, 'field_file', explode('/', $entry)[0]]);
        $this->get('/p/katalog')->assertOk()->assertSee($url)->assertSee($download);
        $this->get($url)->assertOk()->assertSee('Unduh brosur');
        $this->get($download)->assertDownload('brosur.pdf');
        MenuItem::factory()->for($menu)->create();
        $this->get($url)->assertNotFound();
        $this->get($download)->assertNotFound();
    }

    public function test_page_metadata_and_cover_are_copied_to_an_independent_draft(): void
    {
        Storage::fake('local');
        $admin = User::factory()->admin()->create();
        $input = $this->payload(Menu::factory()->create());
        $input['appearance'] += ['meta_title' => 'Koleksi pilihan', 'meta_description' => 'Ringkasan khusus'];
        $input['share_image'] = UploadedFile::fake()->image('bagikan.png');
        $input['published'] = 1;
        $this->actingAs($admin)->post('/admin/pages', $input)->assertSessionHasNoErrors();
        $page = SitePage::sole();
        $this->get($page->url())->assertOk()->assertSee('property="og:title" content="Koleksi pilihan"', false)
            ->assertSee('Ringkasan khusus')->assertSee('twitter:card')->assertSee('og:image');
        $this->post('/admin/pages/'.$page->id.'/duplicate')->assertRedirect('/admin/pages');
        $copy = SitePage::where('slug', 'katalog-salinan')->sole();
        $this->assertFalse($copy->published);
        $this->assertFalse($copy->show_nav);
        $this->assertSame($page->blocks, $copy->blocks);
        $this->assertNotSame($page->appearance['cover'], $copy->appearance['cover']);
        $this->delete('/admin/pages/'.$page->id);
        Storage::disk('local')->assertMissing($page->appearance['cover'])->assertExists($copy->appearance['cover']);
        auth()->logout();
        $this->get($copy->url())->assertNotFound();
        $this->get(PageSharing::coverUrl($copy))->assertNotFound();
    }

    public function test_site_identity_homepage_and_fallback(): void
    {
        Storage::fake('local');
        $admin = User::factory()->admin()->create();
        $page = SitePage::factory()->create(['title' => 'Beranda pilihan', 'published' => true, 'audience' => 'public']);
        $other = SitePage::factory()->create();
        $base = ['registration_enabled' => 0, 'landing_enabled' => 1];
        $this->actingAs($admin)->put('/admin/settings', $base + ['homepage_id' => $other->id, 'instagram' => 'javascript:alert(1)', 'logo' => UploadedFile::fake()->create('svg.svg')])
            ->assertSessionHasErrors(['homepage_id', 'instagram', 'logo']);
        $this->put('/admin/settings', $base + ['homepage_id' => $page->id, 'site_name' => 'Galeri Kita', 'accent' => '#214477', 'logo' => UploadedFile::fake()->image('logo.png'),
            'favicon' => UploadedFile::fake()->image('icon.jpg'), 'hero_title' => 'Selamat berbelanja', 'show_features' => 0, 'show_faq' => 0, 'meta_description' => 'Produk lokal',
            'allow_index' => 0, 'contact_email' => 'halo@example.org', 'footer' => 'Toko contoh', 'instagram' => 'https://instagram.com/example'])
            ->assertSessionHasNoErrors();
        $logo = SiteSetting::current()->option('logo');
        $this->get('/')->assertOk()->assertSee('Galeri Kita')->assertSee('Beranda pilihan')->assertSee('halo@example.org')->assertSee('noindex')
            ->assertSee('Toko contoh')->assertSee('https://instagram.com/example')->assertSee('#214477');
        $this->get('/site-assets/logo')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/site-assets/favicon')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get('/site-assets/contact_email')->assertNotFound();
        $this->delete('/admin/pages/'.$page->id)->assertRedirect();
        $this->assertNull(SiteSetting::current()->fresh()->homepage_id);
        $this->get('/')->assertOk()->assertSee('Selamat berbelanja')->assertSee('Produk lokal')->assertDontSee('Fitur bawaan')->assertDontSee('Pertanyaan umum');
        $this->put('/admin/settings', $base + ['remove_logo' => 1])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($logo);
        $this->get('/site-assets/logo')->assertNotFound();
        $this->get('/admin/settings')->assertOk()->assertSee('Galeri Kita');
    }
}
