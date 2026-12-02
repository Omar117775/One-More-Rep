<?php

namespace Tests\Feature;

use App\Models\KnowledgeDocument;
use App\Models\KnowledgeSource;
use App\Support\Uploads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesKnowledge;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;
use Tests\Support\ImageFixtures;

/** UPLOADS_ENABLED: exercise images and knowledge documents work when on; when off the field is hidden and any upload is refused with 422 and nothing is written. */
class UploadsToggleTest extends FeatureTestCase
{
    use CreatesKnowledge;
    use CreatesTrainingData;
    use CreatesUsers;

    private function png(string $name = 'bench.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, ImageFixtures::png());
    }

    private function sourceId(): int
    {
        $this->useFakeEmbedder();

        $id = (int) $this->postJson('/api/v1/admin/knowledge/sources', [
            'title' => 'Synthetic Guide', 'publisher' => 'Fixture Press', 'license' => 'Test fixture (synthetic)',
            'rights_note' => 'Synthetic text written for tests.', 'language' => 'en',
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/admin/knowledge/sources/{$id}/approve")->assertOk();

        return $id;
    }

    // --------------------------------------------------------------- exercise images

    public function test_enabled_the_admin_form_shows_the_field_and_an_image_is_stored(): void
    {
        Storage::fake('public');
        $admin = $this->createSuperAdmin();
        $exercise = $this->makeExercise();

        $this->actingAs($admin)->get("/admin/exercises/{$exercise->id}/edit")->assertOk()
            ->assertSee('name="image"', false)
            ->assertDontSee('Image uploads are temporarily disabled on this server.');

        $this->actingAs($admin)->put("/admin/exercises/{$exercise->id}", ['image' => $this->png()])->assertRedirect('/admin/exercises');
        $this->assertNotNull($exercise->fresh()->image_path);
        Storage::disk('public')->assertExists($exercise->fresh()->image_path);

        Sanctum::actingAs($admin);
        $this->post('/api/v1/admin/exercises', ['name' => 'Cable Fly', 'muscle_group' => 'chest', 'equipment' => 'cable', 'instructions' => 'Squeeze.', 'image' => $this->png('fly.png')], ['Accept' => 'application/json'])
            ->assertCreated();
    }

    public function test_disabled_the_admin_form_hides_the_field_and_shows_the_note_but_existing_images_still_render(): void
    {
        Storage::fake('public');
        $admin = $this->createSuperAdmin();
        $exercise = $this->makeExercise();
        $this->actingAs($admin)->put("/admin/exercises/{$exercise->id}", ['image' => $this->png()])->assertRedirect();
        $path = $exercise->fresh()->image_path;

        config(['uploads.enabled' => false]);

        $this->actingAs($admin)->get("/admin/exercises/{$exercise->id}/edit")->assertOk()
            ->assertDontSee('name="image"', false)
            ->assertSee('Image uploads are temporarily disabled on this server.')
            ->assertSee($exercise->fresh()->imageUrl(), false);
        $this->actingAs($admin)->get('/admin/exercises/create')->assertOk()->assertDontSee('name="image"', false);

        // Nothing was deleted.
        Storage::disk('public')->assertExists($path);
        $this->assertSame($path, $exercise->fresh()->image_path);
    }

    public function test_disabled_an_admin_web_exercise_update_with_an_image_is_rejected_and_nothing_changes(): void
    {
        Storage::fake('public');
        config(['uploads.enabled' => false]);
        $admin = $this->createSuperAdmin();
        $exercise = $this->makeExercise();

        $this->actingAs($admin)->put("/admin/exercises/{$exercise->id}", ['name' => 'Renamed Press', 'image' => $this->png()])
            ->assertSessionHasErrors(['image' => 'Image uploads are temporarily disabled on this server.']);

        $fresh = $exercise->fresh();
        $this->assertSame('Barbell Bench Press', $fresh->name);
        $this->assertNull($fresh->image_path);
        $this->assertSame([], Storage::disk('public')->allFiles());

        $this->actingAs($admin)->post('/admin/exercises', ['name' => 'New Fly', 'muscle_group' => 'chest', 'equipment' => 'cable', 'instructions' => 'x', 'image' => $this->png()])
            ->assertSessionHasErrors('image');
        $this->assertDatabaseMissing('exercises', ['name' => 'New Fly']);

        // Without an image the same update still works.
        $this->actingAs($admin)->put("/admin/exercises/{$exercise->id}", ['name' => 'Renamed Press'])->assertRedirect();
        $this->assertSame('Renamed Press', $exercise->fresh()->name);
    }

    public function test_disabled_the_admin_api_rejects_an_image_with_422_and_saves_nothing(): void
    {
        Storage::fake('public');
        config(['uploads.enabled' => false]);
        Sanctum::actingAs($this->createSuperAdmin());
        $exercise = $this->makeExercise();

        $this->post('/api/v1/admin/exercises', ['name' => 'Cable Fly', 'muscle_group' => 'chest', 'equipment' => 'cable', 'instructions' => 'x', 'image' => $this->png()], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('errors.image.0', 'Image uploads are temporarily disabled on this server.');
        $this->assertDatabaseMissing('exercises', ['name' => 'Cable Fly']);

        $this->post("/api/v1/admin/exercises/{$exercise->id}", ['_method' => 'PATCH', 'name' => 'Changed', 'image' => $this->png()], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('errors.image.0', 'Image uploads are temporarily disabled on this server.');

        $this->assertSame('Barbell Bench Press', $exercise->fresh()->name);
        $this->assertNull($exercise->fresh()->image_path);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_the_message_is_translated_to_arabic(): void
    {
        config(['uploads.enabled' => false]);
        $admin = $this->createSuperAdmin();
        $exercise = $this->makeExercise();
        $ar = json_decode((string) file_get_contents(lang_path('ar.json')), true);

        $this->assertArrayHasKey('Image uploads are temporarily disabled on this server.', $ar);
        $this->assertArrayHasKey('Document uploads are temporarily disabled on this server.', $ar);

        $this->actingAs($admin)->withUnencryptedCookie('omr_locale', 'ar')->get("/admin/exercises/{$exercise->id}/edit")->assertOk()
            ->assertSee($ar['Image uploads are temporarily disabled on this server.']);
    }

    // --------------------------------------------------------------- knowledge documents

    public function test_enabled_a_knowledge_document_uploads_and_the_form_is_visible(): void
    {
        Storage::fake('local');
        $admin = $this->createSuperAdmin();
        Sanctum::actingAs($admin);
        $source = $this->sourceId();

        $this->post("/api/v1/admin/knowledge/sources/{$source}/documents", ['file' => UploadedFile::fake()->createWithContent('a.txt', "Protein fixture one.\n\nHydration fixture two.")], ['Accept' => 'application/json'])
            ->assertStatus(201);

        $this->actingAs($admin)->get("/admin/knowledge/{$source}")->assertOk()->assertSee('name="file"', false);
    }

    public function test_disabled_the_knowledge_form_is_hidden_and_an_upload_is_rejected_with_nothing_stored(): void
    {
        Storage::fake('local');
        $admin = $this->createSuperAdmin();
        Sanctum::actingAs($admin);
        $source = $this->sourceId();
        config(['uploads.enabled' => false]);

        $this->actingAs($admin)->get("/admin/knowledge/{$source}")->assertOk()
            ->assertDontSee('name="file"', false)
            ->assertSee('Document uploads are temporarily disabled on this server.');

        $file = UploadedFile::fake()->createWithContent('a.txt', "Protein fixture one.\n\nHydration fixture two.");
        $this->post("/api/v1/admin/knowledge/sources/{$source}/documents", ['file' => $file], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('errors.file.0', 'Document uploads are temporarily disabled on this server.');

        $this->actingAs($admin)->post("/admin/knowledge/{$source}/documents", ['file' => $file])->assertSessionHasErrors('file');

        $this->assertSame(0, KnowledgeDocument::query()->count());
        $this->assertSame(1, KnowledgeSource::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_uploads_enabled_falls_back_to_the_legacy_flag_and_defaults_to_on(): void
    {
        $this->assertTrue((bool) config('uploads.enabled'));
        $this->assertTrue(Uploads::enabled());
        config(['uploads.enabled' => false]);
        $this->assertFalse(Uploads::enabled());
    }
}
