<?php

namespace Tests\Feature;

use App\Models\Component;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ApiHelpers;
use Tests\TestCase;

class ComponentTest extends TestCase
{
    use RefreshDatabase, ApiHelpers;

    public function test_admin_can_list_components(): void
    {
        $admin = $this->createAdmin();
        $this->createComponent(['name' => 'hero']);
        $this->createComponent(['name' => 'footer']);

        $this->withHeaders($this->apiHeaders($admin))
            ->getJson('/api/components')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_components_can_be_filtered_by_name(): void
    {
        $admin = $this->createAdmin();
        $this->createComponent(['name' => 'hero-besar']);
        $this->createComponent(['name' => 'footer']);

        $this->withHeaders($this->apiHeaders($admin))
            ->getJson('/api/components?search=hero')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'hero-besar');
    }

    public function test_non_admin_cannot_access_components(): void
    {
        $user = $this->createUser();

        $this->withHeaders($this->apiHeaders($user))
            ->getJson('/api/components')
            ->assertStatus(403);
    }

    public function test_admin_can_create_component(): void
    {
        $admin = $this->createAdmin();

        $this->withHeaders($this->apiHeaders($admin))
            ->postJson('/api/components', [
                'name' => 'hero',
                'html' => '<h1>Halo</h1>',
                'data' => '{"foo":"bar"}',
                'style' => 'color:red',
                'script' => 'console.log(1)',
            ])
            ->assertOk()
            ->assertJson(['message' => 'Component baru berhasil dibuat'])
            ->assertJsonPath('data.name', 'hero');

        $this->assertDatabaseHas('components', ['name' => 'hero']);
    }

    public function test_creating_duplicate_component_name_returns_existing_component(): void
    {
        $admin = $this->createAdmin();
        $existing = $this->createComponent(['name' => 'hero']);

        $this->withHeaders($this->apiHeaders($admin))
            ->postJson('/api/components', ['name' => 'hero'])
            ->assertOk()
            ->assertJsonPath('data.id', $existing->id);

        $this->assertSame(1, Component::where('name', 'hero')->count());
    }

    public function test_admin_can_attach_component_to_page_with_auto_order(): void
    {
        $admin = $this->createAdmin();
        $page = $this->createPage();

        $response = $this->withHeaders($this->apiHeaders($admin))
            ->postJson('/api/components', [
                'name' => 'hero',
                'page' => $page->id,
            ])
            ->assertOk()
            ->assertJsonPath('listComponent.order_number', 1);

        $this->assertDatabaseHas('list_components', [
            'page_id' => $page->id,
            'component_id' => $response->json('data.id'),
            'order_number' => 1,
        ]);

        $this->withHeaders($this->apiHeaders($admin))
            ->postJson('/api/components', [
                'name' => 'footer',
                'page' => $page->id,
            ])
            ->assertOk()
            ->assertJsonPath('listComponent.order_number', 2);
    }

    public function test_component_creation_validates_required_name(): void
    {
        $admin = $this->createAdmin();

        $this->withHeaders($this->apiHeaders($admin))
            ->postJson('/api/components', ['html' => '<p>x</p>'])
            ->assertStatus(400);
    }

    public function test_attaching_component_to_unknown_page_returns_400(): void
    {
        $admin = $this->createAdmin();

        $this->withHeaders($this->apiHeaders($admin))
            ->postJson('/api/components', [
                'name' => 'hero',
                'page' => '00000000-0000-0000-0000-000000000000',
            ])
            ->assertStatus(400);
    }

    public function test_admin_can_show_component(): void
    {
        $admin = $this->createAdmin();
        $component = $this->createComponent();

        $this->withHeaders($this->apiHeaders($admin))
            ->getJson('/api/components/'.$component->id)
            ->assertOk()
            ->assertJsonPath('data.id', $component->id);

        $this->withHeaders($this->apiHeaders($admin))
            ->getJson('/api/components/999999')
            ->assertStatus(404);
    }

    public function test_admin_can_update_component(): void
    {
        $admin = $this->createAdmin();
        $component = $this->createComponent(['name' => 'hero']);

        $this->withHeaders($this->apiHeaders($admin))
            ->putJson('/api/components/'.$component->id, [
                'name' => 'hero-baru',
                'html' => '<h2>Baru</h2>',
                'data' => '{"a":1}',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'hero-baru');

        $this->assertDatabaseHas('components', ['id' => $component->id, 'name' => 'hero-baru']);
    }

    public function test_update_component_returns_404_when_missing(): void
    {
        $admin = $this->createAdmin();

        $this->withHeaders($this->apiHeaders($admin))
            ->putJson('/api/components/999999', ['name' => 'x'])
            ->assertStatus(404);
    }

    public function test_destroy_only_detaches_from_given_page(): void
    {
        $admin = $this->createAdmin();
        $page = $this->createPage();
        $otherPage = $this->createPage();
        $component = $this->createComponent();
        $this->attachComponent($page, $component, 1);
        $this->attachComponent($otherPage, $component, 1);

        $this->withHeaders($this->apiHeaders($admin))
            ->deleteJson('/api/components/'.$component->id.'?page='.$page->id)
            ->assertOk();

        $this->assertDatabaseMissing('list_components', [
            'page_id' => $page->id,
            'component_id' => $component->id,
        ]);
        $this->assertDatabaseHas('list_components', [
            'page_id' => $otherPage->id,
            'component_id' => $component->id,
        ]);
        $this->assertDatabaseHas('components', ['id' => $component->id]);
    }

    public function test_destroy_with_all_flag_removes_component(): void
    {
        $admin = $this->createAdmin();
        $page = $this->createPage();
        $component = $this->createComponent();
        $this->attachComponent($page, $component);

        $this->withHeaders($this->apiHeaders($admin))
            ->deleteJson('/api/components/'.$component->id.'?all=1')
            ->assertOk();

        $this->assertDatabaseMissing('components', ['id' => $component->id]);
        $this->assertDatabaseMissing('list_components', ['component_id' => $component->id]);
    }

    public function test_destroy_all_returns_404_when_component_missing(): void
    {
        $admin = $this->createAdmin();

        $this->withHeaders($this->apiHeaders($admin))
            ->deleteJson('/api/components/999999?all=1')
            ->assertStatus(404);
    }
}
