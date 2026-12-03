<?php

namespace Tests\Feature;

use App\Models\Pages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ApiHelpers;
use Tests\TestCase;

class PageTest extends TestCase
{
    use RefreshDatabase, ApiHelpers;

    public function test_admin_can_list_all_pages(): void
    {
        $admin = $this->createAdmin();
        $this->createPage(['title' => 'Satu']);
        $this->createPage(['title' => 'Dua']);

        $this->withHeaders($this->apiHeaders($admin))
            ->getJson('/api/pages')
            ->assertOk()
            ->assertJsonPath('data.total', 2)
            ->assertJsonCount(2, 'data.data');
    }

    public function test_non_admin_cannot_list_pages(): void
    {
        $user = $this->createUser();

        $this->withHeaders($this->apiHeaders($user))
            ->getJson('/api/pages')
            ->assertStatus(403);
    }

    public function test_user_with_other_role_cannot_list_pages(): void
    {
        $user = $this->createUser();
        DB::table('roles')->insert([
            'name' => 'editor',
            'description' => 'Editor',
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withHeaders($this->apiHeaders($user))
            ->getJson('/api/pages')
            ->assertStatus(403);
    }

    public function test_published_page_list_only_returns_available_pages(): void
    {
        $published = $this->createPage(['url' => 'publik', 'publish' => true]);
        $this->createPage(['url' => 'draft', 'publish' => false]);
        $this->createPage(['url' => 'masa-depan', 'publish' => true, 'publish_time' => now()->addDay()]);
        $this->createPage(['url' => 'home', 'publish' => true]);
        $this->createPage(['url' => 'login', 'publish' => true]);
        $this->createPage(['url' => 'register', 'publish' => true]);

        $response = $this->getJson('/api/pages-publish')->assertOk();

        $response->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.id', $published->id)
            ->assertJsonPath('data.data.0.url', 'publik');
    }

    public function test_public_page_can_be_viewed_by_url_with_components(): void
    {
        $page = $this->createPage(['url' => 'tentang']);
        $component = $this->createComponent(['name' => 'hero']);
        $this->attachComponent($page, $component);

        $this->getJson('/api/page/tentang')
            ->assertOk()
            ->assertJsonPath('data.url', 'tentang')
            ->assertJsonCount(1, 'components')
            ->assertJsonPath('components.0.components.name', 'hero');
    }

    public function test_draft_or_unknown_public_page_returns_404(): void
    {
        $this->createPage(['url' => 'draft', 'publish' => false]);

        $this->getJson('/api/page/draft')->assertStatus(404);
        $this->getJson('/api/page/tidak-ada')->assertStatus(404);
    }

    public function test_admin_can_create_page(): void
    {
        $admin = $this->createAdmin();

        $response = $this->withHeaders($this->apiHeaders($admin))
            ->postJson('/api/pages', [
                'title' => 'Halaman Baru',
                'type' => 'page',
                'meta_keyword' => 'seo',
                'meta_decryption' => 'deskripsi',
                'publish' => true,
                'publish_time' => '2026-01-01 00:00:00',
                'show_comment' => false,
                'url' => 'halaman-baru',
            ]);

        $response->assertOk()
            ->assertJson(['message' => 'Page baru berhasil dibuat'])
            ->assertJsonPath('data.url', 'halaman-baru');

        $this->assertDatabaseHas('pages', [
            'url' => 'halaman-baru',
            'title' => 'Halaman Baru',
            'type' => 'page',
        ]);
    }

    public function test_create_page_validates_input(): void
    {
        $admin = $this->createAdmin();
        $headers = $this->apiHeaders($admin);

        $this->withHeaders($headers)->postJson('/api/pages', [])
            ->assertStatus(400);

        $this->withHeaders($headers)->postJson('/api/pages', [
            'title' => 'Invalid',
            'type' => 'bukan-tipe',
            'publish' => true,
            'show_comment' => false,
            'url' => 'invalid',
        ])->assertStatus(400);

        $existing = $this->createPage(['url' => 'duplikat']);

        $this->withHeaders($headers)->postJson('/api/pages', [
            'title' => 'Duplikat',
            'type' => 'page',
            'publish' => true,
            'show_comment' => false,
            'url' => $existing->url,
        ])->assertStatus(400);
    }

    public function test_admin_can_show_page_with_components(): void
    {
        $admin = $this->createAdmin();
        $page = $this->createPage();
        $component = $this->createComponent();
        $this->attachComponent($page, $component);

        $this->withHeaders($this->apiHeaders($admin))
            ->getJson('/api/pages/'.$page->id)
            ->assertOk()
            ->assertJsonPath('data.id', $page->id)
            ->assertJsonCount(1, 'components');
    }

    public function test_show_page_returns_404_when_missing(): void
    {
        $admin = $this->createAdmin();

        $this->withHeaders($this->apiHeaders($admin))
            ->getJson('/api/pages/00000000-0000-0000-0000-000000000000')
            ->assertStatus(404);
    }

    public function test_admin_can_update_page(): void
    {
        $admin = $this->createAdmin();
        $page = $this->createPage(['title' => 'Judul Lama', 'url' => 'lama']);

        $this->withHeaders($this->apiHeaders($admin))
            ->putJson('/api/pages/'.$page->id, [
                'title' => 'Judul Baru',
                'type' => 'post',
                'meta_keyword' => 'baru',
                'meta_decryption' => 'deskripsi baru',
                'publish' => false,
                'publish_time' => '2026-02-02 10:00:00',
                'show_comment' => true,
                'url' => 'baru',
            ])
            ->assertOk()
            ->assertJsonPath('data.title', 'Judul Baru');

        $page->refresh();
        $this->assertSame('Judul Baru', $page->title);
        $this->assertSame('post', $page->type);
        $this->assertSame('baru', $page->url);
        $this->assertFalse((bool) $page->publish);
    }

    public function test_partial_update_does_not_erase_other_fields(): void
    {
        $admin = $this->createAdmin();
        $page = $this->createPage(['title' => 'Judul Tetap', 'url' => 'tetap']);

        $this->withHeaders($this->apiHeaders($admin))
            ->putJson('/api/pages/'.$page->id, ['publish' => false])
            ->assertOk();

        $page->refresh();
        $this->assertFalse((bool) $page->publish);
        $this->assertSame('Judul Tetap', $page->title);
        $this->assertSame('tetap', $page->url);

        $this->withHeaders($this->apiHeaders($admin))
            ->putJson('/api/pages/'.$page->id, ['title' => 'Judul Diubah'])
            ->assertOk();

        $page->refresh();
        $this->assertSame('Judul Diubah', $page->title);
        $this->assertSame('tetap', $page->url);
    }

    public function test_update_page_validates_and_returns_404(): void
    {
        $admin = $this->createAdmin();
        $page = $this->createPage();
        $headers = $this->apiHeaders($admin);

        $this->withHeaders($headers)
            ->putJson('/api/pages/'.$page->id, ['type' => 'salah'])
            ->assertStatus(400);

        $other = $this->createPage(['url' => 'sudah-dipakai']);

        $this->withHeaders($headers)
            ->putJson('/api/pages/'.$page->id, ['url' => $other->url])
            ->assertStatus(400);

        $this->withHeaders($headers)
            ->putJson('/api/pages/00000000-0000-0000-0000-000000000000', ['publish' => true])
            ->assertStatus(404);
    }

    public function test_admin_can_delete_page(): void
    {
        $admin = $this->createAdmin();
        $page = $this->createPage();

        $this->withHeaders($this->apiHeaders($admin))
            ->deleteJson('/api/pages/'.$page->id)
            ->assertOk()
            ->assertJson(['message' => 'Page berhasil dihapus']);

        $this->assertDatabaseMissing('pages', ['id' => $page->id]);
    }

    public function test_admin_can_delete_page_with_components_and_comments(): void
    {
        $admin = $this->createAdmin();
        $page = $this->createPage(['url' => 'hapus-dengan-anak']);
        $component = $this->createComponent(['name' => 'hero']);
        $this->attachComponent($page, $component);

        $user = $this->createUser();
        DB::table('comments')->insert([
            'page_id' => $page->id,
            'message' => 'Komentar',
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withHeaders($this->apiHeaders($admin))
            ->deleteJson('/api/pages/'.$page->id)
            ->assertOk()
            ->assertJson(['message' => 'Page berhasil dihapus']);

        $this->assertDatabaseMissing('pages', ['id' => $page->id]);
        $this->assertDatabaseMissing('list_components', ['page_id' => $page->id]);
        $this->assertDatabaseMissing('comments', ['page_id' => $page->id]);
        $this->assertDatabaseHas('components', ['id' => $component->id]);
    }

    public function test_delete_page_returns_404_when_missing(): void
    {
        $admin = $this->createAdmin();

        $this->withHeaders($this->apiHeaders($admin))
            ->deleteJson('/api/pages/00000000-0000-0000-0000-000000000000')
            ->assertStatus(404);
    }

    public function test_duplicate_roles_do_not_shadow_admin_access(): void
    {
        $user = $this->createUser();

        DB::table('roles')->insert([
            'name' => 'editor',
            'description' => 'Editor',
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('roles')->insert([
            'name' => 'admin',
            'description' => 'Administrator',
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withHeaders($this->apiHeaders($user))
            ->getJson('/api/pages')
            ->assertOk();
    }

    public function test_public_content_cache_is_invalidated_when_content_changes(): void
    {
        $this->createPage(['url' => 'cache-satu']);
        $this->getJson('/api/pages-publish')->assertJsonPath('data.total', 1);

        $this->createPage(['url' => 'cache-dua']);
        $this->getJson('/api/pages-publish')->assertJsonPath('data.total', 2);

        $page = $this->createPage(['url' => 'detail-cache']);
        $this->getJson('/api/page/detail-cache')->assertJsonCount(0, 'components');

        $this->attachComponent($page, $this->createComponent());
        $this->getJson('/api/page/detail-cache')->assertJsonCount(1, 'components');
    }
}
