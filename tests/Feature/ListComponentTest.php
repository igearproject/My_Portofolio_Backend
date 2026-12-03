<?php

namespace Tests\Feature;

use App\Models\listComponent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ApiHelpers;
use Tests\TestCase;

class ListComponentTest extends TestCase
{
    use RefreshDatabase, ApiHelpers;

    public function test_admin_can_list_list_components(): void
    {
        $admin = $this->createAdmin();
        $page = $this->createPage();
        $component = $this->createComponent();
        $this->attachComponent($page, $component);

        $this->withHeaders($this->apiHeaders($admin))
            ->getJson('/api/list-components')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonCount(1, 'data.data');
    }

    public function test_non_admin_cannot_access_list_components(): void
    {
        $user = $this->createUser();

        $this->withHeaders($this->apiHeaders($user))
            ->getJson('/api/list-components')
            ->assertStatus(403);
    }

    public function test_admin_can_add_list_component_with_auto_order(): void
    {
        $admin = $this->createAdmin();
        $page = $this->createPage();
        $component = $this->createComponent();

        $this->withHeaders($this->apiHeaders($admin))
            ->postJson('/api/list-components', [
                'page_id' => $page->id,
                'component_id' => $component->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.order_number', 1);

        $this->assertDatabaseHas('list_components', [
            'page_id' => $page->id,
            'component_id' => $component->id,
            'order_number' => 1,
        ]);
    }

    public function test_admin_can_add_list_component_with_explicit_order(): void
    {
        $admin = $this->createAdmin();
        $page = $this->createPage();
        $component = $this->createComponent();

        $this->withHeaders($this->apiHeaders($admin))
            ->postJson('/api/list-components', [
                'page_id' => $page->id,
                'component_id' => $component->id,
                'order_number' => 7,
            ])
            ->assertOk()
            ->assertJsonPath('data.order_number', 7);
    }

    public function test_add_list_component_validates_input(): void
    {
        $admin = $this->createAdmin();
        $headers = $this->apiHeaders($admin);

        $this->withHeaders($headers)->postJson('/api/list-components', [])
            ->assertStatus(400);

        $this->withHeaders($headers)->postJson('/api/list-components', [
            'page_id' => 'bukan-uuid',
            'component_id' => 'bukan-integer',
        ])->assertStatus(400);
    }

    public function test_add_list_component_rejects_missing_references(): void
    {
        $admin = $this->createAdmin();
        $page = $this->createPage();

        $this->withHeaders($this->apiHeaders($admin))
            ->postJson('/api/list-components', [
                'page_id' => $page->id,
                'component_id' => 999999,
            ])
            ->assertStatus(400);
    }

    public function test_admin_can_show_list_component(): void
    {
        $admin = $this->createAdmin();
        $page = $this->createPage();
        $component = $this->createComponent();
        $list = $this->attachComponent($page, $component);

        $this->withHeaders($this->apiHeaders($admin))
            ->getJson('/api/list-components/'.$list->id)
            ->assertOk()
            ->assertJsonPath('data.id', $list->id);

        $this->withHeaders($this->apiHeaders($admin))
            ->getJson('/api/list-components/999999')
            ->assertStatus(404);
    }

    public function test_admin_can_update_list_component(): void
    {
        $admin = $this->createAdmin();
        $page = $this->createPage();
        $component = $this->createComponent();
        $list = $this->attachComponent($page, $component, 1);

        $this->withHeaders($this->apiHeaders($admin))
            ->putJson('/api/list-components/'.$list->id, ['order_number' => 5])
            ->assertOk()
            ->assertJsonPath('data.order_number', 5);

        $list->refresh();
        $this->assertSame(5, (int) $list->order_number);
        $this->assertSame($page->id, $list->page_id);
        $this->assertSame($component->id, (int) $list->component_id);
    }

    public function test_update_list_component_returns_404_when_missing(): void
    {
        $admin = $this->createAdmin();

        $this->withHeaders($this->apiHeaders($admin))
            ->putJson('/api/list-components/999999', ['order_number' => 2])
            ->assertStatus(404);
    }

    public function test_admin_can_change_order_number(): void
    {
        $admin = $this->createAdmin();
        $page = $this->createPage();
        $component = $this->createComponent();
        $list = $this->attachComponent($page, $component, 5);

        $this->withHeaders($this->apiHeaders($admin))
            ->putJson('/api/list-components/'.$list->id.'/order-number', ['up' => 'true'])
            ->assertOk()
            ->assertJsonPath('data.order_number', 4);

        $this->withHeaders($this->apiHeaders($admin))
            ->putJson('/api/list-components/'.$list->id.'/order-number')
            ->assertOk()
            ->assertJsonPath('data.order_number', 5);
    }

    public function test_change_order_number_returns_404_when_missing(): void
    {
        $admin = $this->createAdmin();

        $this->withHeaders($this->apiHeaders($admin))
            ->putJson('/api/list-components/999999/order-number')
            ->assertStatus(404);
    }

    public function test_admin_can_delete_list_component(): void
    {
        $admin = $this->createAdmin();
        $page = $this->createPage();
        $component = $this->createComponent();
        $list = $this->attachComponent($page, $component);

        $this->withHeaders($this->apiHeaders($admin))
            ->deleteJson('/api/list-components/'.$list->id)
            ->assertOk();

        $this->assertDatabaseMissing('list_components', ['id' => $list->id]);
        $this->assertDatabaseHas('components', ['id' => $component->id]);
    }

    public function test_delete_list_component_returns_404_when_missing(): void
    {
        $admin = $this->createAdmin();

        $this->withHeaders($this->apiHeaders($admin))
            ->deleteJson('/api/list-components/999999')
            ->assertStatus(404);
    }
}
