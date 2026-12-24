<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\MenuFile;
use App\Models\MenuItem;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MenuFieldTest extends TestCase
{
    use DatabaseMigrations;

    private const PRODUCT = ['name' => 'Produk', 'slug' => 'produk', 'table_name' => 'products', 'section' => 'workspace', 'icon' => 'box', 'sort_order' => 10, 'is_active' => 1];

    private User $admin;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->member = User::factory()->create();
        $this->actingAs($this->admin);
    }

    private function createMenu(array $fields): Menu
    {
        $this->post('/admin/menus', self::PRODUCT + [
            'table_columns' => [['options' => ''] + Menu::DEFAULT_COLUMNS[0], ...$fields],
            'access' => [2 => ['view' => 1, 'create' => 1, 'edit' => 1, 'delete' => 1]],
        ])->assertSessionHasNoErrors()->assertRedirect('/admin/menus');

        return Menu::where('slug', 'produk')->firstOrFail();
    }

    private function fields(Menu $menu): array
    {
        return array_map(fn (array $column): array => ['options' => ''] + $column, $menu->fresh()->columns());
    }

    private function upload(string $name = 'Bukti 1.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($name, 25, 'application/pdf');
    }

    public function test_role_requirements_drive_form_validation_and_nullable_schema_on_existing_products(): void
    {
        $menu = $this->createMenu([['label' => 'Harga beli', 'column_name' => 'cost', 'type' => 'number', 'required' => 1, 'visible' => 1]]);
        $path = '/admin/menus/'.$menu->id;
        $this->get($path.'/edit')->assertOk()->assertSee('Wajib diisi per role')
            ->assertSee('name="table_columns[1][required_roles][1]"', false)->assertSee('name="table_columns[1][required_roles][2]"', false);
        $columns = $this->fields($menu);
        $key = $columns[1]['key'];
        $this->post($menu->url(), ['title' => 'Lama', $key => 900])->assertRedirect($menu->url());
        $columns[1]['required_roles'] = [Role::ADMIN => 'required', Role::MEMBER => 'optional'];
        $this->put($path, self::PRODUCT + ['table_columns' => $columns])->assertSessionHasNoErrors()->assertRedirect('/admin/menus');
        $this->assertTrue(collect(Schema::getColumns('products'))->firstWhere('name', 'cost')['nullable']);
        $this->assertDatabaseHas('products', ['judul' => 'Lama', 'cost' => 900]);
        $this->post($menu->url(), ['title' => 'Tanpa harga'])->assertSessionHasErrors($key);
        $this->actingAs($this->member)->get($menu->url().'/create')->assertOk()->assertSee('(opsional)');
        $this->post($menu->url(), ['title' => 'Baru'])->assertRedirect($menu->url());
        $row = $menu->items()->latest('id')->firstOrFail();
        $this->assertNull($row->columnValue($key));
        $this->put($menu->url().'/'.$row->id, ['title' => 'Boleh kosong', $key => null])->assertRedirect($menu->url());
        $this->actingAs($this->admin)->put($menu->url().'/'.$row->id, ['title' => 'Ditolak'])->assertSessionHasErrors($key);
        $columns[1]['required_roles'][Role::MEMBER] = 'default';
        $this->put($path, self::PRODUCT + ['table_columns' => $columns])->assertSessionHasErrors('table_columns');
        $this->put($menu->url().'/'.$row->id, ['title' => 'Lengkap', $key => 0])->assertRedirect($menu->url());
        $this->put($path, self::PRODUCT + ['table_columns' => $columns])->assertRedirect('/admin/menus');
        $this->assertFalse(collect(Schema::getColumns('products'))->firstWhere('name', 'cost')['nullable']);
        $this->actingAs($this->member->fresh())->post($menu->url(), ['title' => 'Ditolak'])->assertSessionHasErrors($key);
    }

    public function test_optional_hidden_price_allows_member_creation_without_leaking_or_overwriting_price(): void
    {
        $menu = $this->createMenu([['label' => 'Harga beli', 'type' => 'number', 'required' => 0, 'visible' => 1,
            'admin_only' => 1, 'required_roles' => [1 => 'required', 2 => 'default']]]);
        $key = $menu->columns()[1]['key'];
        $this->post($menu->url(), ['title' => 'Buku'])->assertSessionHasErrors($key);
        $this->post($menu->url(), ['title' => 'Laptop', $key => 450000])->assertRedirect($menu->url());
        $this->actingAs($this->member)->get($menu->url().'/create')->assertOk()->assertDontSee('Harga beli');
        $this->post($menu->url(), ['title' => 'Buku'])->assertRedirect($menu->url());
        $this->post($menu->url(), ['title' => 'Buku', $key => 50])->assertSessionHasErrors($key);
        $this->put($menu->url().'/'.$menu->items()->oldest('id')->firstOrFail()->id, ['title' => 'Laptop baru'])->assertRedirect($menu->url());
        $this->assertDatabaseHas('products', ['judul' => 'Laptop baru', 'harga_beli' => 450000]);
        $this->assertDatabaseHas('products', ['judul' => 'Buku', 'harga_beli' => null]);
    }

    public function test_only_admin_can_set_valid_requirements_and_optional_title_has_a_relation_label(): void
    {
        $menu = $this->createMenu([]);
        $columns = $this->fields($menu);
        $path = '/admin/menus/'.$menu->id;
        $columns[0]['required_roles'] = [999 => 'required'];
        $this->put($path, self::PRODUCT + ['table_columns' => $columns])->assertSessionHasErrors('table_columns');
        $columns[0]['required_roles'] = [2 => 'unknown'];
        $this->put($path, self::PRODUCT + ['table_columns' => $columns])->assertSessionHasErrors('table_columns.0.required_roles.2');
        $columns[0]['required_roles'] = [2 => 'optional'];
        $this->put($path, self::PRODUCT + ['table_columns' => $columns])->assertRedirect('/admin/menus');
        $this->actingAs($this->member)->post($menu->url(), ['title' => null])->assertRedirect($menu->url());
        $id = $menu->items()->firstOrFail()->id;
        $this->assertSame('Data #'.$id, $menu->relationLabels($this->member)->get($id));
        $role = Role::factory()->create(['permissions' => ['view-menus', 'edit-menus']]);
        $manager = User::factory()->for($role)->create();
        $this->actingAs($manager)->put($path, self::PRODUCT + ['table_columns' => $columns])->assertSessionHasErrors('table_columns.0.required_roles');
        unset($columns[0]['required_roles']);
        $this->put($path, self::PRODUCT + ['table_columns' => $columns])->assertRedirect('/admin/menus');
        $this->assertSame('optional', $menu->fresh()->columns()[0]['required_roles'][2]);
    }

    public function test_private_uploads_are_kept_replaced_removed_and_cleaned_after_record_deletion(): void
    {
        $disk = Storage::fake('local');
        $menu = $this->createMenu([['label' => 'Lampiran', 'type' => 'file', 'required' => 0, 'visible' => 1, 'required_roles' => [1 => 'required']]]);
        $key = $menu->columns()[1]['key'];
        $url = $menu->url();
        $this->get($url.'/create')->assertOk()->assertSee('multipart/form-data')->assertSee('type="file"', false);
        $this->post($url, ['title' => 'Gagal'])->assertSessionHasErrors($key);
        foreach (['file.pdf', $this->upload('skrip.php'), UploadedFile::fake()->create('dok.pdf', 11000, 'application/pdf'),
            UploadedFile::fake()->create('salah.pdf', 12, 'text/html')] as $invalid) {
            $this->post($url, ['title' => 'Gagal', $key => $invalid])->assertSessionHasErrors($key);
        }
        $this->assertCount(0, $disk->allFiles());
        $this->post($url, ['title' => 'Daftar', $key => $this->upload()])->assertSessionHasNoErrors()->assertRedirect($url);
        $item = $menu->items()->firstOrFail();
        $path = $url.'/'.$item->id;
        $file = $path.'/files/'.$key;
        $old = MenuFile::path($menu, $key, $item->columnValue($key));
        $disk->assertExists($old);
        $this->get($url)->assertOk()->assertSee('Bukti 1.pdf')->assertDontSee($old);
        $this->get($path.'/edit')->assertOk()->assertSee('Bukti 1.pdf')->assertDontSee('remove_files[');
        $this->get($file)->assertOk()->assertDownload('Bukti 1.pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get($path.'/files/title')->assertNotFound();
        $this->put($path, ['title' => 'Tetap', $key => null])->assertRedirect($url);
        $this->put($path, ['title' => 'Wajib', 'remove_files' => [$key => 1]])->assertSessionHasErrors('remove_files');
        $disk->assertExists($old);
        $this->post($path, ['_method' => 'PUT', 'title' => 'Baru', $key => $this->upload('Pengganti.pdf')])->assertRedirect($url);
        $disk->assertMissing($old);
        $this->get($file)->assertDownload('Pengganti.pdf');
        $this->actingAs($this->member)->put($path, ['title' => 'Konflik', $key => $this->upload(), 'remove_files' => [$key => 1]])->assertSessionHasErrors($key);
        $this->put($path, ['title' => 'Hapus', 'remove_files' => [$key => 1]])->assertRedirect($url);
        $this->get($file)->assertNotFound();
        $this->assertCount(0, $disk->allFiles());
        $this->put($path, ['title' => 'Lain', $key => $this->upload()])->assertRedirect($url);
        $this->assertCount(1, $disk->allFiles());
        $this->delete($path)->assertRedirect($url);
        $this->assertCount(0, $disk->allFiles());
    }

    public function test_a_failed_database_write_discards_the_new_upload_and_keeps_the_previous_file(): void
    {
        $disk = Storage::fake('local');
        $menu = $this->createMenu([['label' => 'Dokumen', 'type' => 'file', 'required' => 1, 'visible' => 1]]);
        $key = $menu->columns()[1]['key'];
        $this->post($menu->url(), ['title' => 'Lama', $key => $this->upload()])->assertRedirect($menu->url());
        $item = $menu->items()->firstOrFail();
        $old = MenuFile::path($menu, $key, $item->columnValue($key));
        MenuItem::updating(function (): void {
            throw ValidationException::withMessages(['item' => 'Pembaruan dibatalkan.']);
        });
        $this->put($menu->url().'/'.$item->id, ['title' => 'Baru', $key => $this->upload('Baru.pdf')])
            ->assertSessionHasErrors('item');
        $this->assertSame([$old], $disk->allFiles());
        $this->assertSame($item->columnValue($key), $item->fresh()->columnValue($key));
    }

    public function test_download_checks_owner_column_mode_and_menu_even_with_a_direct_url(): void
    {
        Storage::fake('local');
        $menu = $this->createMenu([
            ['label' => 'Lampiran', 'type' => 'file', 'required' => 0, 'visible' => 1, 'column_access' => [2 => 'view']],
            ['label' => 'Pemilik', 'type' => 'relation', 'source_menu_id' => Menu::catalog()->get('users')->id,
                'assign_creator' => 1, 'column_name' => 'user_id', 'required' => 1, 'visible' => 0],
        ]);
        $key = $menu->columns()[1]['key'];
        $this->post($menu->url(), ['title' => 'Admin', $key => $this->upload()])->assertRedirect($menu->url());
        $item = $menu->items()->firstOrFail();
        $path = $menu->url().'/'.$item->id;
        $file = $path.'/files/'.$key;
        $this->actingAs($this->member)->get($file)->assertDownload('Bukti 1.pdf');
        $this->get($path.'/edit')->assertOk()->assertSee('Bukti 1.pdf')->assertDontSee('type="file"', false);
        $this->put($path, ['title' => 'Gagal', $key => $this->upload()])->assertSessionHasErrors($key);
        $this->put($path, ['title' => 'Gagal', 'remove_files' => [$key => 1]])->assertSessionHasErrors('remove_files');
        $this->member->role->update(['data_scopes' => [$menu->key() => ['view' => 'own']]]);
        $this->get($file)->assertForbidden();
        $item->forceFill(['user_id' => $this->member->id])->save();
        $this->get($file)->assertOk();
        $this->member->role->update(['column_access' => [$menu->key() => [$key => 'hidden']]]);
        $this->get($file)->assertForbidden();
        $this->get($menu->url())->assertDontSee('Bukti 1.pdf');
        $this->member->role->update(['permissions' => [], 'column_access' => null]);
        $this->get($file)->assertForbidden();
    }

    public function test_editor_rejects_empty_markup_and_displays_only_safe_formatting(): void
    {
        $menu = $this->createMenu([['label' => 'Isi artikel', 'type' => 'editor', 'required' => 0, 'visible' => 1,
            'required_roles' => [1 => 'required'], 'column_access' => [2 => 'view']]]);
        $key = $menu->columns()[1]['key'];
        $url = $menu->url();
        $this->get($url.'/create')->assertOk()->assertSee('contenteditable="true"', false)->assertSee('Daftar bernomor');
        $this->post($url, ['title' => 'Kosong', $key => '<p>&nbsp;<br></p><script>abc</script>'])->assertSessionHasErrors($key);
        $html = '<h2 onclick="alert(9)">Judul</h2><p>Halo <strong>teman 🌿</strong> &amp; kolega.</p>'
            .'<a href="javascript:alert(2)">Tautan</a><img src=x onerror="alert(3)"><script>bad()</script><svg onload="alert(4)"></svg>';
        $this->post($url, ['title' => 'Posting', $key => $html])->assertSessionHasNoErrors()->assertRedirect($url);
        $item = $menu->items()->firstOrFail();
        $path = $url.'/'.$item->id;
        $clean = '<h2>Judul</h2><p>Halo <strong>teman 🌿</strong> &amp; kolega.</p>Tautan';
        $this->assertSame($clean, $item->columnValue($key));
        $this->get($url)->assertOk()->assertSee($clean, false)->assertDontSee('alert(')->assertDontSee('bad()');
        $this->get($path.'/edit')->assertOk()->assertSee($clean, false);
        $this->put($path, ['title' => 'Perbarui', $key => '<ul><li>Bagus</li></ul>'])->assertRedirect($url);
        $this->actingAs($this->member)->get($path.'/edit')->assertOk()->assertSee('<li>Bagus</li>', false)->assertDontSee('contenteditable');
        $this->put($path, ['title' => 'Ditolak', $key => '<p>Timpa</p>'])->assertSessionHasErrors($key);
        $this->post($url, ['title' => 'Tanpa isi'])->assertRedirect($url);
    }
}
