<?php

namespace Tests\Concerns;

use App\Models\Component;
use App\Models\Image;
use App\Models\listComponent;
use App\Models\Pages;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

trait ApiHelpers
{
    protected function createAdmin(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);

        DB::table('roles')->insert([
            'name' => 'admin',
            'description' => 'Administrator',
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    protected function createUser(array $attributes = []): User
    {
        return User::factory()->create($attributes);
    }

    protected function apiHeaders($user): array
    {
        return $this->apiHeadersFromToken($user->createToken('test')->plainTextToken);
    }

    protected function apiHeadersFromToken(string $token): array
    {
        return [
            'Authorization' => 'Bearer '.$token,
        ];
    }

    protected function createPage(array $attributes = []): Pages
    {
        return Pages::create(array_merge([
            'title' => 'Judul Halaman',
            'type' => 'page',
            'publish' => true,
            'publish_time' => now()->subHour()->format('Y-m-d H:i:s'),
            'show_comment' => false,
            'url' => 'halaman-'.uniqid(),
        ], $attributes));
    }

    protected function createComponent(array $attributes = []): Component
    {
        return Component::create(array_merge([
            'name' => 'komponen-'.uniqid(),
            'html' => '<h1>Halo</h1>',
            'data' => json_encode(['foo' => 'bar']),
        ], $attributes));
    }

    protected function attachComponent(Pages $page, Component $component, int $order = 1): listComponent
    {
        return listComponent::create([
            'order_number' => $order,
            'page_id' => $page->id,
            'component_id' => $component->id,
        ]);
    }

    protected function createImage(array $attributes = []): Image
    {
        return Image::create(array_merge([
            'name_file' => 'gambar-'.uniqid().'.png',
            'alt_text' => 'Gambar uji',
        ], $attributes));
    }
}
