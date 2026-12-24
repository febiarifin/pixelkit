<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\MenuFile;
use App\Models\MenuItem;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MenuImagePreviewTest extends TestCase
{
    use DatabaseMigrations;

    private Menu $menu;

    private User $member;

    private const KEY = 'field_gallery';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->actingAs(User::factory()->admin()->create());
        $this->member = User::factory()->create();
        $this->menu = Menu::factory()->create(['table_columns' => [
            Menu::DEFAULT_COLUMNS[0],
            ['key' => self::KEY, 'label' => 'Galeri', 'type' => 'file', 'visible' => true, 'required' => false, 'options' => [], 'file_multiple' => true],
            ['key' => 'field_owner', 'label' => 'Pemilik', 'type' => 'relation', 'column_name' => 'user_id', 'options' => [],
                'source_menu_id' => Menu::catalog()->get('users')->id, 'visible' => false, 'required' => true, 'assign_creator' => true],
        ]]);
        $this->member->role->update(['permissions' => ['view-'.$this->menu->key(), 'edit-'.$this->menu->key()]]);
    }

    private function png(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name.'.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='
        ));
    }

    private function upload(array $files): MenuItem
    {
        $this->post($this->menu->url(), ['title' => 'Katalog', self::KEY => $files])
            ->assertSessionHasNoErrors()->assertRedirect($this->menu->url());

        return $this->menu->items()->latest('id')->firstOrFail();
    }

    private function preview(MenuItem $item, int $index = 0): string
    {
        $ids = array_keys(MenuFile::entries($item->columnValue(self::KEY)));

        return route('menu.preview', [$this->menu->slug, $item, self::KEY, $ids[$index]]);
    }

    public function test_create_edit_and_table_offer_previews_for_images_and_keep_document_downloads_separate(): void
    {
        $url = $this->menu->url();
        $this->get($url.'/create')->assertOk()->assertSee('data-pending-images', false)
            ->assertSee('data-file-drop', false)->assertSee('Seret dan lepas file di sini')
            ->assertSee('data-remove-pending', false)->assertSee('Hapus dari pilihan')
            ->assertSee('data-image-viewer', false)->assertSee('Tutup pratinjau')->assertSee('Gambar berikutnya');
        $row = $this->upload([$this->png('Depan'), UploadedFile::fake()->create('Brosur.pdf', 8, 'application/pdf'), $this->png('Belakang')]);
        $first = $this->preview($row);
        $document = $this->preview($row, 1);
        $last = $this->preview($row, 2);
        foreach ([$url, $url.'/'.$row->id.'/edit'] as $page) {
            $this->get($page)->assertOk()->assertSee('href="'.$first.'"', false)
                ->assertSee('src="'.$first.'?thumb=1"', false)->assertSee('Perbesar Depan.png')
                ->assertSee('src="'.$last.'?thumb=1"', false)->assertSee('data-image-viewer', false)
                ->assertSee('Brosur.pdf')->assertDontSee($document, false)->assertDontSee('menu-files/');
        }
        $this->get($document)->assertNotFound();
        $this->get($url.'/'.$row->id.'/edit')->assertOk()->assertSee('data-file-drop', false)
            ->assertSee('data-remove-pending', false)->assertSee('name="remove_files['.self::KEY.'][]"', false);
        $this->get($url)->assertDontSee('data-file-drop', false);
        $this->get(str_replace('/preview', '', $document))->assertDownload('Brosur.pdf');
        $this->get(str_replace('/preview', '', $first))->assertDownload('Depan.png');
        $response = $this->get($first)->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Cross-Origin-Resource-Policy', 'same-origin');
        $this->assertStringContainsString('inline', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame('image/png', getimagesizefromstring($response->streamedContent())['mime']);
        $this->get($first.'?thumb=1')->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_single_file_preview_renders_a_small_thumbnail_and_returns_the_original_for_zoom(): void
    {
        if (! function_exists('imagejpeg')) {
            $this->markTestSkipped('Membutuhkan GD dengan dukungan JPEG.');
        }
        $columns = $this->menu->columns();
        unset($columns[1]['file_multiple']);
        $this->menu->update(['table_columns' => $columns]);
        $url = $this->menu->url();
        $this->post($url, ['title' => 'Kaos', self::KEY => UploadedFile::fake()->image('kaos.jpg', 800, 500)])->assertRedirect($url);
        $row = $this->menu->items()->firstOrFail();
        $preview = $this->preview($row);
        $this->get($url)->assertSee('src="'.$preview.'?thumb=1"', false);
        $this->get($url.'/'.$row->id.'/edit')->assertSee('Perbesar kaos.jpg')->assertSee('data-pending-images', false)
            ->assertSee('Seret dan lepas satu file')->assertSee('data-file-drop', false);
        $small = $this->get($preview.'?thumb=1')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame([192, 120], array_slice(getimagesizefromstring($small->streamedContent()), 0, 2));
        $original = $this->get($preview)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame([800, 500], array_slice(getimagesizefromstring($original->streamedContent()), 0, 2));
        $this->put($url.'/'.$row->id, ['title' => 'Baru', self::KEY => $this->png('Baru')])->assertRedirect($url);
        $this->get($preview)->assertNotFound();
        $this->get($this->preview($row->fresh()))->assertOk();
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_preview_checks_file_contents_and_rejects_missing_or_unrelated_files(): void
    {
        $row = $this->upload([$this->png('Asli')]);
        $other = $this->upload([$this->png('Beda')]);
        $url = $this->preview($row);
        $this->get(str_replace('/'.$row->id.'/files/', '/'.$other->id.'/files/', $url))->assertNotFound();
        $this->get(str_replace('/'.self::KEY.'/', '/title/', $url))->assertNotFound();
        $path = MenuFile::path($this->menu, self::KEY, $row->columnValue(self::KEY));
        Storage::disk('local')->put($path, '<svg onload="alert(1)"></svg>');
        $this->get($url)->assertNotFound();
        $this->get($url.'?thumb=1')->assertNotFound();
        Storage::disk('local')->delete($path);
        $this->get($url)->assertNotFound();
    }

    public function test_preview_respects_ownership_read_only_hidden_and_revoked_menu_permissions(): void
    {
        $row = $this->upload([$this->png('Privat')]);
        $preview = $this->preview($row);
        $key = $this->menu->key();
        $edit = $this->menu->url().'/'.$row->id.'/edit';
        $this->member->role->update(['column_access' => [$key => [self::KEY => 'view']], 'data_scopes' => [$key => ['view' => 'own']]]);
        $this->actingAs($this->member)->get($preview)->assertForbidden();
        $this->get($preview.'?thumb=1')->assertForbidden();
        $row->forceFill(['user_id' => $this->member->id])->save();
        $this->get($preview)->assertOk();
        $this->get($edit)->assertSee($preview, false)->assertDontSee('data-pending-images', false)
            ->assertDontSee('data-file-drop', false)->assertDontSee('data-remove-pending', false);
        $this->member->role->update(['column_access' => [$key => [self::KEY => 'hidden']]]);
        $this->get($preview)->assertForbidden();
        $this->get($preview.'?thumb=1')->assertForbidden();
        $this->get($edit)->assertDontSee('Privat.png')->assertDontSee($preview, false);
        $this->get($this->menu->url())->assertDontSee('Privat.png')->assertDontSee($preview, false);
        $this->member->role->update(['permissions' => [], 'column_access' => null]);
        $this->get($preview)->assertForbidden();
        auth()->logout();
        $this->get($preview)->assertRedirect(route('login'));
    }
}
