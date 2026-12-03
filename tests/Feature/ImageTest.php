<?php

namespace Tests\Feature;

use App\Models\Image;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\ApiHelpers;
use Tests\TestCase;

class ImageTest extends TestCase
{
    use RefreshDatabase, ApiHelpers;

    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }

        parent::tearDown();
    }

    private function realPngUpload(string $name = 'pixel.png'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'png_');
        file_put_contents($path, base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='
        ));
        $this->tempFiles[] = $path;

        return new UploadedFile($path, $name, 'image/png', null, true);
    }

    public function test_admin_can_list_images(): void
    {
        $admin = $this->createAdmin();
        $this->createImage(['name_file' => 'a.png']);
        $this->createImage(['name_file' => 'b.png']);

        $this->withHeaders($this->apiHeaders($admin))
            ->getJson('/api/images')
            ->assertOk()
            ->assertJsonPath('data.total', 2)
            ->assertJsonStructure(['data', 'baseUrlImage'])
            ->assertJsonPath('baseUrlImage', url('uploads'));
    }

    public function test_images_can_be_filtered_by_file_name(): void
    {
        $admin = $this->createAdmin();
        $this->createImage(['name_file' => 'hero-banner.png']);
        $this->createImage(['name_file' => 'logo.png']);

        $this->withHeaders($this->apiHeaders($admin))
            ->getJson('/api/images?search=hero')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.name_file', 'hero-banner.png');
    }

    public function test_non_admin_cannot_access_images(): void
    {
        $user = $this->createUser();

        $this->withHeaders($this->apiHeaders($user))
            ->getJson('/api/images')
            ->assertStatus(403);
    }

    public function test_admin_can_upload_image(): void
    {
        $admin = $this->createAdmin();

        $response = $this->withHeaders($this->apiHeaders($admin))
            ->post('/api/images', [
                'image' => $this->realPngUpload(),
                'alt_text' => 'Gambar uji',
            ], ['Accept' => 'application/json']);

        $response->assertOk()->assertJson(['message' => 'File successfully uploaded']);

        $image = Image::latest('id')->firstOrFail();
        $filePath = public_path('uploads/'.$image->name_file);

        $this->assertFileExists($filePath);
        $this->assertSame('Gambar uji', $image->alt_text);

        @unlink($filePath);
    }

    public function test_upload_rejects_non_image_file(): void
    {
        $admin = $this->createAdmin();
        $file = UploadedFile::fake()->create('dokumen.txt', 10, 'text/plain');

        $this->withHeaders($this->apiHeaders($admin))
            ->post('/api/images', ['image' => $file], ['Accept' => 'application/json'])
            ->assertStatus(400);
    }

    public function test_upload_requires_image(): void
    {
        $admin = $this->createAdmin();

        $this->withHeaders($this->apiHeaders($admin))
            ->post('/api/images', [], ['Accept' => 'application/json'])
            ->assertStatus(400);
    }

    public function test_admin_can_show_image(): void
    {
        $admin = $this->createAdmin();
        $image = $this->createImage();

        $this->withHeaders($this->apiHeaders($admin))
            ->getJson('/api/images/'.$image->id)
            ->assertOk()
            ->assertJsonPath('data.id', $image->id);

        $this->withHeaders($this->apiHeaders($admin))
            ->getJson('/api/images/999999')
            ->assertStatus(404);
    }

    public function test_admin_can_update_image(): void
    {
        $admin = $this->createAdmin();
        $image = $this->createImage(['name_file' => 'lama.png']);

        $this->withHeaders($this->apiHeaders($admin))
            ->putJson('/api/images/'.$image->id, [
                'name_file' => 'baru.png',
                'alt_text' => 'Alt baru',
            ])
            ->assertOk()
            ->assertJsonPath('data.name_file', 'baru.png');

        $this->assertDatabaseHas('images', ['id' => $image->id, 'name_file' => 'baru.png']);
    }

    public function test_update_image_validates_unique_name_and_returns_404(): void
    {
        $admin = $this->createAdmin();
        $image = $this->createImage(['name_file' => 'a.png']);
        $other = $this->createImage(['name_file' => 'b.png']);
        $headers = $this->apiHeaders($admin);

        $this->withHeaders($headers)
            ->putJson('/api/images/'.$image->id, ['name_file' => $other->name_file])
            ->assertStatus(400);

        $this->withHeaders($headers)
            ->putJson('/api/images/999999', ['name_file' => 'c.png'])
            ->assertStatus(404);
    }

    public function test_admin_can_delete_image_and_file(): void
    {
        $admin = $this->createAdmin();
        $image = $this->createImage(['name_file' => 'hapus-'.uniqid().'.png']);
        $filePath = public_path('uploads/'.$image->name_file);
        file_put_contents($filePath, 'dummy');

        $this->withHeaders($this->apiHeaders($admin))
            ->deleteJson('/api/images/'.$image->id)
            ->assertOk();

        $this->assertFileDoesNotExist($filePath);
        $this->assertDatabaseMissing('images', ['id' => $image->id]);
    }

    public function test_delete_image_returns_404_when_missing(): void
    {
        $admin = $this->createAdmin();

        $this->withHeaders($this->apiHeaders($admin))
            ->deleteJson('/api/images/999999')
            ->assertStatus(404);
    }
}
