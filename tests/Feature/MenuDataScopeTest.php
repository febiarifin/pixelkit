<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MenuDataScopeTest extends TestCase
{
    use DatabaseMigrations;

    private Menu $posts;

    private User $admin;

    private User $writer;

    private User $other;

    private const MENU = ['name' => 'Artikel', 'slug' => 'artikel', 'icon' => 'book', 'section' => 'workspace', 'sort_order' => 10, 'is_active' => 1];

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->writer = User::factory()->create();
        $this->other = User::factory()->create();
        $this->actingAs($this->admin);
        $this->posts = Menu::factory()->create(self::MENU + [
            'table_name' => 'posts', 'table_columns' => [
                Menu::DEFAULT_COLUMNS[0],
                ['key' => 'field_owner', 'label' => 'Penulis', 'column_name' => 'user_id', 'type' => 'relation',
                    'source_menu_id' => Menu::where('system_key', 'users')->value('id'), 'visible' => true, 'required' => false, 'options' => []],
            ],
        ]);
    }

    private function postBy(?User $owner, string $title): MenuItem
    {
        return MenuItem::factory()->for($this->posts)->create(['title' => $title, 'field_owner' => $owner?->id]);
    }

    private function permissions(): array
    {
        return array_map(fn (string $action): string => $action.'-'.$this->posts->key(), $this->posts->actions());
    }

    private function configure(array $scopes, array $extra = []): void
    {
        $this->actingAs($this->admin)->put('/admin/roles/2', [
            'permissions' => [...$this->permissions(), ...$extra],
            'scopes' => [$this->posts->key() => $scopes],
        ])->assertSessionHasNoErrors()->assertRedirect('/admin/roles');
        $this->actingAs($this->writer->fresh());
    }

    public function test_own_visibility_filters_rows_search_totals_and_direct_actions(): void
    {
        $mine = $this->postBy($this->writer, 'Tulisan saya');
        $foreign = $this->postBy($this->other, 'Draf rahasia');
        $unowned = $this->postBy(null, 'Tanpa pemilik');
        $this->configure(['view' => 'own']);
        $url = $this->posts->url();
        $this->get($url)->assertOk()->assertSee('Tulisan saya')->assertDontSee('Draf rahasia')->assertDontSee('Tanpa pemilik')
            ->assertViewHas('items', fn ($items): bool => $items->total() === 1);
        $this->get($url.'?q=rahasia')->assertOk()->assertDontSee('Draf rahasia')->assertViewHas('items', fn ($items): bool => $items->total() === 0);
        foreach ([$foreign, $unowned] as $record) {
            $path = $url.'/'.$record->id;
            $this->get($path.'/edit')->assertForbidden();
            $this->put($path, ['title' => 'Ganti'])->assertForbidden();
            $this->delete($path)->assertForbidden();
            $this->assertModelExists($record);
        }
        $this->get($url.'/'.$mine->id.'/edit')->assertOk();
        $this->put($url.'/'.$mine->id, ['title' => 'Diubah'])->assertRedirect($url);
        $this->assertDatabaseHas('posts', ['id' => $mine->id, 'judul' => 'Diubah', 'user_id' => $this->writer->id]);
        $this->delete($url.'/'.$mine->id)->assertRedirect($url);
        $this->assertModelMissing($mine);
        $this->actingAs($this->admin)->get($url)->assertSee('Draf rahasia')->assertSee('Tanpa pemilik');
    }

    public function test_all_view_and_independent_edit_and_delete_limits_control_buttons_and_writes(): void
    {
        $mine = $this->postBy($this->writer, 'Milik saya');
        $other = $this->postBy($this->other, 'Milik orang lain');
        $url = $this->posts->url();
        $path = $url.'/'.$other->id;
        $this->configure(['view' => 'all', 'edit' => 'own', 'delete' => 'all']);
        $this->get($url)->assertOk()->assertSee('Milik orang lain')->assertSee('Edit Milik saya')
            ->assertDontSee('Edit Milik orang lain')->assertSee('Hapus Milik orang lain');
        $this->get($path.'/edit')->assertForbidden();
        $this->put($path, ['title' => 'Ganti'])->assertForbidden();
        $this->delete($path)->assertRedirect($url);

        $other = $this->postBy($this->other, 'Data lainnya');
        $path = $url.'/'.$other->id;
        $this->configure(['view' => 'all', 'edit' => 'all', 'delete' => 'own'], ['view-users']);
        $this->get($url)->assertSee('Edit Data lainnya')->assertDontSee('Hapus Data lainnya')->assertSee('Hapus Milik saya');
        $this->put($path, ['title' => 'Diubah oleh editor'])->assertRedirect($url);
        $this->put($path, ['title' => 'Ambil alih', 'field_owner' => $this->writer->id])->assertSessionHasErrors('field_owner');
        $this->delete($path)->assertForbidden();
        $this->assertDatabaseHas('posts', ['id' => $other->id, 'judul' => 'Diubah oleh editor', 'user_id' => $this->other->id]);
        $this->delete($url.'/'.$mine->id)->assertRedirect($url);
    }

    public function test_restricted_accounts_get_server_assigned_ownership_even_for_manual_relations(): void
    {
        $this->configure(['view' => 'own']);
        $url = $this->posts->url();
        $this->get($url.'/create')->assertOk()->assertSee('Diisi otomatis')->assertDontSee('name="field_owner"', false);
        $this->post($url, ['title' => 'Tolak', 'field_owner' => $this->other->id])->assertSessionHasErrors('field_owner');
        $this->post($url, ['title' => 'Simpan', 'user_id' => $this->other->id])->assertRedirect($url);
        $item = $this->posts->items()->sole();
        $this->assertSame($this->writer->id, (int) $item->user_id);
        $this->put($url.'/'.$item->id, ['title' => 'Ganti', 'field_owner' => null])->assertSessionHasErrors('field_owner');
        $this->assertSame($this->writer->id, (int) $item->fresh()->user_id);
    }

    public function test_menu_editor_and_role_editor_share_scopes_without_resetting_unrelated_permissions(): void
    {
        $key = $this->posts->key();
        $path = '/admin/menus/'.$this->posts->id;
        $this->get($path.'/edit')->assertOk()->assertSee('name="scopes[2][view]"', false)->assertSee('Data sendiri')->assertSee('Semua data')
            ->assertDontSee('name="scopes[1]', false)->assertDontSee('name="scopes[2][create]"', false);
        $form = self::MENU + ['access' => [2 => ['view' => 1, 'edit' => 1, 'delete' => 1]]];
        $this->put($path, $form + ['scopes' => [2 => ['view' => 'all', 'edit' => 'own', 'delete' => 'own']]])->assertRedirect('/admin/menus');
        $member = Role::findOrFail(2);
        $this->assertTrue($member->ownOnly($this->posts, 'edit'));
        $this->assertFalse($member->ownOnly($this->posts, 'view'));
        $this->assertContains('view-dashboard', $member->grants());
        $this->get('/admin/roles/2/edit')->assertOk()->assertSee('name="scopes['.$key.'][edit]"', false)->assertSee('Cakupan Edit Artikel');
        $this->get('/admin/roles')->assertOk()->assertSee('Edit · sendiri');
        $snapshot = $member->menuAccessSummary($this->posts);
        $this->put('/admin/roles/2', ['permissions' => $this->permissions(), 'scopes' => [$key => ['view' => 'own']]])->assertRedirect('/admin/roles');
        $this->put($path, $form + ['original_access' => [2 => $snapshot], 'scopes' => [2 => ['view' => 'all', 'edit' => 'own', 'delete' => 'own']]])
            ->assertRedirect('/admin/menus');
        $this->assertTrue($member->fresh()->ownOnly($this->posts, 'view'));
        $this->put($path, $form + ['original_access' => [2 => $snapshot], 'scopes' => [2 => ['view' => 'all', 'edit' => 'all', 'delete' => 'all']]])
            ->assertSessionHasErrors('access');
        $this->put($path, self::MENU + ['access' => [2 => ['view' => 0]]])->assertRedirect('/admin/menus');
        $this->assertNull($member->fresh()->data_scopes);
    }

    public function test_scoped_source_choices_labels_and_validation_do_not_leak_other_users_rows(): void
    {
        $mine = $this->postBy($this->writer, 'Acuan saya');
        $foreign = $this->postBy($this->other, 'Acuan tersembunyi');
        $notes = Menu::factory()->create(['table_columns' => [
            Menu::DEFAULT_COLUMNS[0],
            ['key' => 'description', 'label' => 'Artikel', 'type' => 'relation', 'source_menu_id' => $this->posts->id,
                'required' => true, 'visible' => true, 'options' => []],
        ]]);
        $linked = MenuItem::factory()->for($notes)->create(['title' => 'Catatan', 'description' => $foreign->id]);
        $this->configure(['view' => 'own'], ['view-'.$notes->key(), 'create-'.$notes->key(), 'edit-'.$notes->key()]);
        $url = $notes->url();
        $this->get($url)->assertOk()->assertSee('Catatan')->assertSee('Terbatas')->assertDontSee('Acuan tersembunyi');
        $this->get($url.'/create')->assertOk()->assertSee('Acuan saya')->assertDontSee('Acuan tersembunyi');
        $this->post($url, ['title' => 'Ditolak', 'description' => $foreign->id])->assertSessionHasErrors('description');
        $this->post($url, ['title' => 'Diizinkan', 'description' => $mine->id])->assertRedirect($url);
        $this->get($url.'/'.$linked->id.'/edit')->assertOk()->assertDontSee('Acuan tersembunyi')->assertSee('tetap dipertahankan');
        $this->put($url.'/'.$linked->id, ['title' => 'Ubah'])->assertRedirect($url);
        $this->assertSame((string) $foreign->id, $linked->fresh()->columnValue('description'));
    }

    public function test_invalid_scopes_and_removing_an_active_owner_column_are_rejected(): void
    {
        $key = $this->posts->key();
        $plain = Menu::factory()->create();
        $this->put('/admin/roles/2', ['permissions' => ['view-'.$plain->key()], 'scopes' => [$plain->key() => ['view' => 'own']]])->assertSessionHasErrors('scopes');
        $this->put('/admin/roles/2', ['permissions' => ['view-users'], 'scopes' => ['users' => ['view' => 'own']]])->assertSessionHasErrors('scopes');
        $this->put('/admin/roles/2', ['permissions' => $this->permissions(), 'scopes' => [$key => ['view' => 'own', 'edit' => 'all']]])->assertSessionHasErrors('scopes');
        $this->put('/admin/roles/2', ['permissions' => $this->permissions(), 'scopes' => [$key => ['view' => 'broken']]])->assertSessionHasErrors('scopes.'.$key.'.view');
        $this->put('/admin/roles/2', ['permissions' => $this->permissions(), 'scopes' => [$key => ['view' => 'own']]])->assertRedirect('/admin/roles');
        $columns = array_map(fn (array $column): array => ['options' => ''] + $column, $this->posts->columns());
        $columns[1]['column_name'] = 'owner_id';
        $path = '/admin/menus/'.$this->posts->id;
        $this->put($path, self::MENU + ['table_columns' => $columns])->assertSessionHasErrors('table_columns');
        $this->assertTrue(Schema::hasColumn('posts', 'user_id'));
        $this->delete($path)->assertRedirect('/admin/menus');
        $this->assertNull(Role::findOrFail(2)->data_scopes);
    }

    public function test_scopes_can_be_set_while_creating_a_menu_or_role(): void
    {
        $fields = [Menu::DEFAULT_COLUMNS[0], $this->posts->columns()[1]];
        $fields[0]['options'] = $fields[1]['options'] = '';
        $fields[1]['key'] = null;
        $this->post('/admin/menus', [
            'name' => 'Produk', 'slug' => 'produk', 'table_columns' => $fields, 'access' => [2 => ['view' => 1]], 'scopes' => [2 => ['view' => 'own']],
        ] + self::MENU)->assertRedirect('/admin/menus');
        $product = Menu::whereSlug('produk')->sole();
        $member = Role::findOrFail(2);
        $this->assertTrue($member->ownOnly($product, 'view'));
        $this->assertFalse($member->ownOnly($this->posts, 'view'));
        $this->post('/admin/roles', ['name' => 'Penulis', 'permissions' => $this->permissions(), 'scopes' => [$this->posts->key() => ['delete' => 'own']]])
            ->assertRedirect('/admin/roles');
        $role = Role::whereName('Penulis')->sole();
        $this->assertTrue($role->ownOnly($this->posts, 'delete'));
        $this->assertFalse($role->ownOnly($this->posts, 'edit'));
    }

    public function test_existing_menu_can_enable_scopes_and_add_owner_relation_in_one_save(): void
    {
        $menu = Menu::factory()->create(['name' => 'Produk', 'slug' => 'products', 'table_name' => 'products']);
        $old = MenuItem::factory()->for($menu)->create(['title' => 'Barang lama']);
        $menuData = $menu->only(['name', 'slug', 'icon', 'section', 'is_active', 'sort_order', 'table_name']);
        $this->configure(['edit' => 'own'], ['view-'.$menu->key()]);
        $fields = array_map(fn (array $column): array => ['options' => ''] + $column, $menu->columns());
        $fields[] = ['key' => null, 'label' => 'Pemilik', 'column_name' => 'user_id', 'type' => 'relation',
            'source_menu_id' => $this->posts->columns()[1]['source_menu_id'], 'assign_creator' => 1, 'required' => 0, 'visible' => 1];
        $this->actingAs($this->admin)->put('/admin/menus/'.$menu->id, $menuData + [
            'table_columns' => $fields, 'access' => [2 => ['view' => 1, 'create' => 1]], 'original_access' => [2 => 'view'],
            'scopes' => [2 => ['view' => 'own']],
        ])->assertSessionHasNoErrors()->assertRedirect('/admin/menus');
        $member = Role::findOrFail(2);
        $this->assertTrue($member->ownOnly($this->posts, 'edit'));
        $this->assertFalse($member->ownOnly($this->posts, 'view'));
        $this->assertTrue($member->ownOnly($menu, 'view'));
        $this->assertDatabaseHas('products', ['id' => $old->id, 'user_id' => null]);
        $this->actingAs($this->writer->fresh())->post($menu->url(), ['title' => 'Milik saya'])->assertRedirect($menu->url());
        $this->get($menu->url())->assertOk()->assertSee('Milik saya')->assertDontSee('Barang lama');
    }

    public function test_delegates_cannot_grant_broader_access_by_either_editor_or_assign_a_stronger_role(): void
    {
        $key = $this->posts->key();
        $limited = Role::factory()->create([
            'permissions' => ['view-'.$key, 'view-menus', 'edit-menus', 'view-roles', 'edit-roles', 'create-roles'],
            'data_scopes' => [$key => ['view' => 'own']],
        ]);
        $actor = User::factory()->for($limited)->create();
        $stronger = Role::factory()->create(['permissions' => ['view-'.$key]]);
        $target = Role::factory()->create(['permissions' => []]);
        $this->assertFalse($actor->canAssignRole($stronger));
        $this->actingAs($actor)->get('/admin/roles/'.$stronger->id.'/edit')->assertForbidden();
        $this->post('/admin/roles', ['name' => 'Lebih luas', 'permissions' => ['view-'.$key]])->assertSessionHasErrors('scopes');
        $this->put('/admin/menus/'.$this->posts->id, self::MENU + [
            'access' => [$target->id => ['view' => 1]], 'scopes' => [$target->id => ['view' => 'all']],
        ])->assertSessionHasErrors('scopes');
        $this->assertSame([], $target->fresh()->grants());
        $this->put('/admin/roles/'.$target->id, ['name' => $target->name, 'permissions' => ['view-'.$key], 'scopes' => [$key => ['view' => 'own']]])
            ->assertRedirect('/admin/roles');
        $this->assertTrue($target->fresh()->ownOnly($this->posts, 'view'));
    }
}
