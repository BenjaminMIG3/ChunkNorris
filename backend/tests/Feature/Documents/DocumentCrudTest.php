<?php

declare(strict_types=1);

namespace Tests\Feature\Documents;

use App\Enums\DocumentStatus;
use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class DocumentCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_upload_list_show_patch_download_delete(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $file = UploadedFile::fake()->createWithContent('notes.txt', 'Contenu confidentiel ChunkNorris');

        $create = $this->post('/api/documents', [
            'file' => $file,
            'title' => 'Notes',
            'description' => 'Demo',
        ], ['Accept' => 'application/json']);

        $create->assertCreated()
            ->assertJsonPath('title', 'Notes')
            ->assertJsonPath('status', DocumentStatus::Ready->value);

        $id = $create->json('id');
        Storage::disk('local')->assertExists(Document::query()->findOrFail($id)->disk_path);

        $this->getJson('/api/documents')
            ->assertOk()
            ->assertJsonPath('data.0.id', $id);

        $this->getJson('/api/documents/'.$id)
            ->assertOk()
            ->assertJsonPath('id', $id);

        $this->patchJson('/api/documents/'.$id, ['title' => 'Notes v2'])
            ->assertOk()
            ->assertJsonPath('title', 'Notes v2');

        $this->get('/api/documents/'.$id.'/download')
            ->assertOk();

        $this->deleteJson('/api/documents/'.$id)
            ->assertNoContent();

        $this->assertDatabaseMissing('documents', ['id' => $id]);
    }

    public function test_other_user_cannot_access_document(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $document = Document::factory()->for($owner)->create([
            'disk_path' => 'documents/x.txt',
        ]);
        Storage::disk('local')->put($document->disk_path, 'secret');

        Sanctum::actingAs($other);

        $this->getJson('/api/documents/'.$document->id)->assertForbidden();
        $this->patchJson('/api/documents/'.$document->id, ['title' => 'Hack'])->assertForbidden();
        $this->get('/api/documents/'.$document->id.'/download')->assertForbidden();
        $this->deleteJson('/api/documents/'.$document->id)->assertForbidden();
    }
}
