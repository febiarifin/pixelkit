<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\MenuFile;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MenuFileSettingsTest extends TestCase
{
    use DatabaseMigrations;

    private const PRODUCT = [
        'name' => 'Produk', 'slug' => 'produk', 'table_name' => 'products',
        'section' => 'workspace', 'icon' => 'box', 'sort_order' => 10, 'is_active' => 1,
    ];

    private const COLUMN = [
        'label' => 'Lampiran', 'column_name' => 'attachments', 'type' => 'file', 'visible' => 1, 'required' => 0,
        'file_extensions' => '.PDF, jpg, JPG, .png', 'file_max_mb' => '0.50', 'file_multiple' => 1,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->actingAs(User::factory()->admin()->create());
    }

    private function createMenu(array $overrides = []): Menu
    {
        $this->post('/admin/menus', self::PRODUCT + [
            'table_columns' => [['options' => ''] + Menu::DEFAULT_COLUMNS[0], $overrides + self::COLUMN],
            'access' => [2 => ['view' => 1, 'create' => 1, 'edit' => 1]],
        ])->assertSessionHasNoErrors()->assertRedirect('/admin/menus');

        return Menu::where('slug', 'produk')->firstOrFail();
    }

    private function menuForm(Menu $menu, array $changes): array
    {
        $columns = $menu->fresh()->columns();

        return self::PRODUCT + ['table_columns' => [
            ['options' => ''] + $columns[0],
            ['options' => ''] + $changes + $columns[1],
        ]];
    }

    private function pdf(string $name, int $size = 10): UploadedFile
    {
        return UploadedFile::fake()->create($name.'.pdf', $size, 'application/pdf');
    }

    public function test_settings_are_per_column_and_validate_the_extension_content_and_size_of_every_file(): void
    {
        $menu = $this->createMenu();
        $field = $menu->columns()[1];
        $key = $field['key'];
        $this->assertSame(['pdf', 'jpg', 'png'], $field['file_extensions']);
        $this->assertSame(0.5, $field['file_max_mb']);
        $this->assertTrue($field['file_multiple']);
        $this->get('/admin/menus/'.$menu->id.'/edit')->assertOk()->assertSee('Pengaturan file')
            ->assertSee('name="table_columns[1][file_extensions]" value="pdf, jpg, png"', false)
            ->assertSee('name="table_columns[1][file_max_mb]" value="0.5"', false)->assertSee('Izinkan unggah lebih dari satu file');
        $form = $this->menuForm($menu, []);
        $form['table_columns'][] = ['label' => 'Tabel', 'type' => 'file', 'visible' => 1, 'required' => 0, 'file_extensions' => 'csv', 'file_multiple' => 0, 'file_max_mb' => 2];
        $this->put('/admin/menus/'.$menu->id, $form)->assertRedirect('/admin/menus');
        $csv = $menu->refresh()->columns()[2]['key'];
        $this->get($menu->url().'/create')->assertOk()->assertSee('name="'.$key.'[]" accept=".pdf,.jpg,.png"', false)
            ->assertSee('data-max-mb="0.5"  multiple', false)->assertSee('name="'.$csv.'" accept=".csv"', false);
        foreach ([$this->pdf('Besar', 513), UploadedFile::fake()->create('salah.pdf', 1, 'image/png'),
            UploadedFile::fake()->create('foto.jpeg', 2, 'image/jpeg'), UploadedFile::fake()->create('file.php', 2, 'application/pdf'), 'tidak valid'] as $invalid) {
            $this->post($menu->url(), ['title' => 'Ditolak', $key => [$this->pdf('Valid'), $invalid]])
                ->assertSessionHasErrors($key.'.1');
        }
        $this->post($menu->url(), ['title' => 'Ditolak', $csv => [$this->pdf('Satu'), $this->pdf('Dua')]])->assertSessionHasErrors($csv);
        $this->post($menu->url(), ['title' => 'Ditolak', $csv => $this->pdf('Satu')])->assertSessionHasErrors($csv);
        $this->assertCount(0, Storage::disk('local')->allFiles());
        $this->assertDatabaseCount('products', 0);
        $this->post($menu->url(), ['title' => 'Diterima', 'upload_count' => 3, $key => [$this->pdf('Satu', 512), $this->pdf('Dua', 512)],
            $csv => UploadedFile::fake()->create('data.CSV', 1536, 'text/plain')])->assertSessionHasNoErrors()->assertRedirect($menu->url());
        $this->assertCount(3, Storage::disk('local')->allFiles());
        $this->get($menu->url())->assertSee('Satu.pdf')->assertSee('Dua.pdf')->assertSee('data.csv');
    }

    public function test_incomplete_batches_are_rejected_without_saving_partial_uploads(): void
    {
        $menu = $this->createMenu();
        $key = $menu->columns()[1]['key'];
        foreach ([2, MenuFile::uploadLimit() + 1] as $count) {
            $this->post($menu->url(), ['title' => 'Tidak lengkap', 'upload_count' => $count, $key => [$this->pdf('Satu')]])
                ->assertSessionHasErrors('upload_count');
        }
        $this->assertDatabaseCount('products', 0);
        $this->assertCount(0, Storage::disk('local')->allFiles());
    }

    public function test_invalid_file_settings_are_rejected_instead_of_falling_back_to_broad_defaults(): void
    {
        $menu = $this->createMenu();
        $path = '/admin/menus/'.$menu->id;
        foreach (['file_extensions' => ['', 'PHP, jpg', 'pdf,*', 'notarealformat', 'html', '../png'],
            'file_max_mb' => [0, -1, '0.001', 'abc', MenuFile::serverLimitMb() + 1],
            'file_multiple' => ['2', 'yes']] as $name => $inputs) {
            foreach ($inputs as $input) {
                $this->put($path, $this->menuForm($menu, [$name => $input]))->assertSessionHasErrors('table_columns.1.'.$name);
            }
        }
        $this->put($path, $this->menuForm($menu, ['type' => 'text']))->assertSessionHasErrors('table_columns');
        $this->assertSame($menu->columns(), $menu->fresh()->columns());
    }

    public function test_multiple_uploads_append_and_remove_individually_without_orphans_or_cross_row_downloads(): void
    {
        $menu = $this->createMenu(['required_roles' => [1 => 'required']]);
        $key = $menu->columns()[1]['key'];
        $url = $menu->url();
        $disk = Storage::disk('local');
        $this->post($url, ['title' => 'Kosong', $key => []])->assertSessionHasErrors($key);
        $this->post($url, ['title' => 'Satu', $key => [$this->pdf('Awal'), $this->pdf('Tetap')]])->assertRedirect($url);
        $row = $menu->items()->firstOrFail();
        $path = $url.'/'.$row->id;
        $files = MenuFile::entries($row->columnValue($key));
        [$first, $second] = array_keys($files);
        $link = $path.'/files/'.$key.'/';
        $this->get($path.'/edit')->assertOk()->assertSee('name="remove_files['.$key.'][]"', false)
            ->assertSee($link.$first, false)->assertSee($link.$second, false);
        $this->get($link.$first)->assertDownload('Awal.pdf');
        $this->get($link.$second)->assertDownload('Tetap.pdf');
        $this->get(rtrim($link, '/'))->assertNotFound();
        $this->put($path, ['title' => 'Kosong', 'remove_files' => [$key => [$first, $second]]])->assertSessionHasErrors($key);
        $this->assertCount(2, $disk->allFiles());
        $this->post($url, ['title' => 'Lain', $key => [$this->pdf('Lain')]])->assertRedirect($url);
        $other = $menu->items()->latest('id')->firstOrFail();
        $foreign = array_key_first(MenuFile::entries($other->columnValue($key)));
        $this->get($link.$foreign)->assertNotFound();
        $this->put($path, ['title' => 'Salah', 'remove_files' => [$key => [$foreign]]])->assertSessionHasErrors($key);
        $this->put($path, ['title' => 'Ganti', 'remove_files' => [$key => [$first]], $key => [$this->pdf('Baru')]])->assertRedirect($url);
        $this->get($link.$first)->assertNotFound();
        $this->get($link.$second)->assertDownload('Tetap.pdf');
        $disk->assertMissing(MenuFile::path($menu, $key, $files[$first]));
        $this->put($path, ['title' => 'Tambah', $key => [$this->pdf('Tambahan')]])->assertRedirect($url);
        $this->assertCount(3, MenuFile::entries($row->fresh()->columnValue($key)));
        $this->put($path, ['title' => 'Edit biasa'])->assertRedirect($url);
        $this->get($path.'/edit')->assertSee('Baru.pdf')->assertSee('Tambahan.pdf')->assertSee('Tetap.pdf');
        $this->delete($path)->assertRedirect($url);
        $this->assertCount(1, $disk->allFiles());
        $this->get($url.'/'.$other->id.'/files/'.$key.'/'.$foreign)->assertDownload('Lain.pdf');
    }

    public function test_single_file_can_be_migrated_to_multiple_and_back_without_losing_existing_files(): void
    {
        $menu = $this->createMenu(['file_multiple' => 0]);
        $key = $menu->columns()[1]['key'];
        $url = $menu->url();
        $admin = '/admin/menus/'.$menu->id;
        $this->post($url, ['title' => 'Arsip', $key => $this->pdf('Lama')])->assertRedirect($url);
        $row = $menu->items()->firstOrFail();
        $path = $url.'/'.$row->id;
        $initial = $row->columnValue($key);
        $this->put($admin, $this->menuForm($menu, ['file_multiple' => 1, 'file_extensions' => 'png']))->assertRedirect('/admin/menus');
        $this->get($path.'/files/'.$key)->assertDownload('Lama.pdf');
        $this->put($path, ['title' => 'Tolak', $key => [$this->pdf('Tidak boleh')]])->assertSessionHasErrors($key.'.0');
        $this->put($path, ['title' => 'Baru', $key => [UploadedFile::fake()->create('baru.png', 10, 'image/png')]])->assertRedirect($url);
        $this->put($admin, $this->menuForm($menu, ['file_multiple' => 0]))->assertSessionHasErrors('table_columns');
        $entries = MenuFile::entries($row->fresh()->columnValue($key));
        $this->assertSame($initial, reset($entries));
        $this->put($path, ['title' => 'Kembali', 'remove_files' => [$key => [array_key_last($entries)]]])->assertRedirect($url);
        $this->put($admin, $this->menuForm($menu, ['file_multiple' => 0]))->assertRedirect('/admin/menus');
        $this->assertSame($initial, $row->fresh()->columnValue($key));
        $this->get($path.'/files/'.$key)->assertDownload('Lama.pdf');
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_multiple_uploads_still_respect_column_access_for_each_file(): void
    {
        $menu = $this->createMenu(['column_access' => [2 => 'view']]);
        $key = $menu->columns()[1]['key'];
        $this->post($menu->url(), ['title' => 'Rahasia', $key => [$this->pdf('A'), $this->pdf('B')]])->assertRedirect($menu->url());
        $row = $menu->items()->firstOrFail();
        $ids = array_keys(MenuFile::entries($row->columnValue($key)));
        $path = $menu->url().'/'.$row->id;
        $member = User::factory()->create();
        $this->actingAs($member)->get($path.'/edit')->assertSee('A.pdf')->assertSee('B.pdf')->assertDontSee('remove_files[');
        $this->put($path, ['title' => 'Coba', 'remove_files' => [$key => $ids]])->assertSessionHasErrors('remove_files');
        $this->put($path, ['title' => 'Coba', $key => [$this->pdf('C')]])->assertSessionHasErrors($key);
        foreach ($ids as $id) {
            $this->get($path.'/files/'.$key.'/'.$id)->assertOk();
        }
        $member->role->update(['column_access' => [$menu->key() => [$key => 'hidden']]]);
        foreach ($ids as $id) {
            $this->get($path.'/files/'.$key.'/'.$id)->assertForbidden();
        }
        $this->get($menu->url())->assertDontSee('A.pdf')->assertDontSee('B.pdf');
        $this->assertCount(2, Storage::disk('local')->allFiles());
    }
}
