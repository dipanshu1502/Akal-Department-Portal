<?php

namespace Tests\Feature;

use App\Department;
use App\ContentRevision;
use App\Media;
use App\MediaCategory;
use App\Notice;
use App\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MediaUploadTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate:fresh', ['--force' => true]);
    }

    public function test_department_admin_uploads_media_for_review_and_public_api_excludes_it_until_published(): void
    {
        Storage::fake('public');
        [$department, $admin] = $this->makeDepartmentAndAdmin('cse');
        $category = MediaCategory::where('name', 'Syllabus')->firstOrFail();

        $response = $this->actingAsTwoFactorAdmin($admin)->post("/api/v1/admin/departments/{$department->id}/media", [
            'file' => UploadedFile::fake()->create('syllabus.pdf', 10, 'application/pdf'),
            'media_type' => 'document',
            'category_id' => $category->id,
            'title' => 'B.Tech Syllabus',
        ], ['Accept' => 'application/json']);

        $response->assertCreated()->assertJsonPath('data.status', 'pending');
        $mediaId = $response->json('data.id');
        $this->assertDatabaseHas('media', [
            'id' => $mediaId,
            'department_id' => $department->id,
            'status' => 'pending',
        ]);
        $this->getJson("/api/v1/public/departments/{$department->slug}/documents")->assertOk()->assertJsonCount(0, 'data');

        $superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'super@example.test',
            'password' => 'password',
            'role' => 'super_admin',
        ]);
        $this->actingAsTwoFactorAdmin($superAdmin)
            ->postJson("/api/v1/admin/media/{$mediaId}/approve")
            ->assertOk();
        $this->postJson("/api/v1/admin/media/{$mediaId}/publish")->assertOk();

        $publicResponse = $this->getJson("/api/v1/public/departments/{$department->slug}/documents");
        $publicResponse->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'B.Tech Syllabus');
        $this->assertArrayNotHasKey('file_path', $publicResponse->json('data.0'));
    }

    public function test_department_admin_cannot_upload_to_an_unassigned_department_or_upload_an_executable_file(): void
    {
        Storage::fake('public');
        [$department, $admin] = $this->makeDepartmentAndAdmin('physics');
        $otherDepartment = Department::create([
            'name' => 'Chemistry',
            'slug' => 'chemistry',
            'is_active' => true,
            'is_published' => true,
        ]);

        $this->actingAsTwoFactorAdmin($admin)
            ->post("/api/v1/admin/departments/{$otherDepartment->id}/media", [
                'file' => UploadedFile::fake()->create('report.pdf', 10, 'application/pdf'),
                'media_type' => 'document',
            ], ['Accept' => 'application/json'])
            ->assertForbidden();

        $this->post("/api/v1/admin/departments/{$department->id}/media", [
            'file' => UploadedFile::fake()->create('script.php', 10, 'text/plain'),
            'media_type' => 'document',
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable();
    }

    public function test_replacing_published_media_keeps_the_previous_version_published_until_approval(): void
    {
        Storage::fake('public');
        [$department, $admin] = $this->makeDepartmentAndAdmin('biology');
        $category = MediaCategory::where('name', 'Department Gallery')->firstOrFail();
        $original = Media::create([
            'department_id' => $department->id,
            'uploaded_by' => $admin->id,
            'category_id' => $category->id,
            'title' => 'Original photo',
            'original_name' => 'original.jpg',
            'stored_name' => 'original.jpg',
            'file_path' => "departments/{$department->id}/images/original.jpg",
            'mime_type' => 'image/jpeg',
            'extension' => 'jpg',
            'file_size' => 100,
            'media_type' => 'image',
            'status' => 'published',
            'published_at' => now(),
        ]);
        Storage::disk('public')->put($original->file_path, 'old');

        $this->actingAsTwoFactorAdmin($admin)->post("/api/v1/admin/media/{$original->id}/replace", [
            'file' => UploadedFile::fake()->createWithContent(
                'replacement.png',
                base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l2cAAAAASUVORK5CYII=')
            ),
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.status', 'pending');

        $this->assertDatabaseHas('media', ['id' => $original->id, 'status' => 'published']);
        $this->getJson("/api/v1/public/departments/{$department->slug}/uploaded-gallery")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Original photo');
    }

    public function test_approving_settings_revision_updates_and_publishes_department_hero_image(): void
    {
        Storage::fake('public');
        [$department, $admin] = $this->makeDepartmentAndAdmin('cse');
        $superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'super@example.test',
            'password' => 'password',
            'role' => 'super_admin',
        ]);
        $path = "departments/{$department->id}/images/hero.png";
        Storage::disk('public')->put($path, 'image');
        $media = Media::create([
            'department_id' => $department->id,
            'uploaded_by' => $admin->id,
            'title' => 'Department hero',
            'original_name' => 'hero.png',
            'stored_name' => 'hero.png',
            'file_path' => $path,
            'mime_type' => 'image/png',
            'extension' => 'png',
            'file_size' => 5,
            'media_type' => 'image',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);
        $revision = ContentRevision::create([
            'department_id' => $department->id,
            'model_type' => 'settings',
            'title' => 'Department profile update',
            'payload' => ['hero_image' => $path, 'tagline' => 'New tagline'],
            'status' => 'pending',
            'user_id' => $admin->id,
            'submitted_at' => now(),
        ]);

        $this->actingAsTwoFactorAdmin($superAdmin)
            ->postJson("/api/v1/admin/revisions/{$revision->id}/approve")
            ->assertOk();

        $this->assertDatabaseHas('departments', [
            'id' => $department->id,
            'hero_image' => $path,
        ]);
        $this->assertDatabaseHas('media', [
            'id' => $media->id,
            'status' => 'published',
            'reviewed_by' => $superAdmin->id,
        ]);

        $publicResponse = $this->getJson("/api/v1/public/departments/{$department->slug}");
        $publicResponse->assertOk();
        $this->assertStringContainsString($path, $publicResponse->json('data.department.hero_image'));
    }

    public function test_publishing_settings_revision_updates_and_publishes_hero_and_hod_photos(): void
    {
        Storage::fake('public');
        [$department, $admin] = $this->makeDepartmentAndAdmin('cse');
        $heroPath = "departments/{$department->id}/images/hero-new.png";
        $hodPath = "departments/{$department->id}/images/hod-new.png";

        foreach ([$heroPath, $hodPath] as $path) {
            Storage::disk('public')->put($path, 'image');
            Media::create([
                'department_id' => $department->id,
                'uploaded_by' => $admin->id,
                'title' => basename($path),
                'original_name' => basename($path),
                'stored_name' => basename($path),
                'file_path' => $path,
                'mime_type' => 'image/png',
                'extension' => 'png',
                'file_size' => 5,
                'media_type' => 'image',
                'status' => 'pending',
                'submitted_at' => now(),
            ]);
        }

        $revision = ContentRevision::create([
            'department_id' => $department->id,
            'model_type' => 'settings',
            'title' => 'Department photo update',
            'payload' => [
                'hero_image' => $heroPath,
                'hod_photo' => $hodPath,
                'tagline' => 'Updated profile',
            ],
            'status' => 'pending',
            'user_id' => $admin->id,
            'submitted_at' => now(),
        ]);
        $superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'super@example.test',
            'password' => 'password',
            'role' => 'super_admin',
        ]);

        $this->actingAsTwoFactorAdmin($superAdmin)
            ->postJson("/api/v1/admin/revisions/{$revision->id}/publish")
            ->assertOk();

        $this->assertDatabaseHas('departments', [
            'id' => $department->id,
            'hero_image' => $heroPath,
        ]);
        $this->assertDatabaseHas('department_settings', [
            'department_id' => $department->id,
            'hod_photo' => $hodPath,
            'tagline' => 'Updated profile',
        ]);
        $this->assertSame(2, Media::where('department_id', $department->id)->where('status', 'published')->count());

        $publicResponse = $this->getJson("/api/v1/public/departments/{$department->slug}")->assertOk();
        $this->assertStringContainsString($heroPath, $publicResponse->json('data.department.hero_image'));
        $this->assertStringContainsString($hodPath, $publicResponse->json('data.settings.hod_photo'));
    }

    public function test_department_admin_cannot_save_settings_directly(): void
    {
        [$department, $admin] = $this->makeDepartmentAndAdmin('cse');

        $this->actingAsTwoFactorAdmin($admin)
            ->putJson("/api/v1/admin/departments/{$department->id}/settings", [
                'tagline' => 'Unapproved tagline',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('department_settings', [
            'department_id' => $department->id,
            'tagline' => 'Unapproved tagline',
        ]);
    }

    public function test_super_admin_direct_save_updates_shared_department_text_fields(): void
    {
        [$department] = $this->makeDepartmentAndAdmin('cse');
        $superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'super@example.test',
            'password' => 'password',
            'role' => 'super_admin',
        ]);

        $this->actingAsTwoFactorAdmin($superAdmin)
            ->putJson("/api/v1/admin/departments/{$department->id}/settings", [
                'short_description' => 'Shared short description',
                'description' => 'Shared department overview',
            ])
            ->assertOk();

        $this->assertDatabaseHas('departments', [
            'id' => $department->id,
            'short_description' => 'Shared short description',
            'description' => 'Shared department overview',
        ]);
    }

    public function test_super_admin_can_upload_a_published_hero_image_while_creating_a_department(): void
    {
        Storage::fake('public');
        $superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'super@example.test',
            'password' => 'password',
            'role' => 'super_admin',
        ]);

        $response = $this->actingAsTwoFactorAdmin($superAdmin)
            ->post('/api/v1/admin/departments', [
                'name' => 'Biotechnology',
                'slug' => 'biotechnology',
                'code' => 'BIO',
                'hero_image_file' => UploadedFile::fake()->createWithContent(
                    'biotechnology-hero.png',
                    base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR4nGNgYAAAAAMAASsJTYQAAAAASUVORK5CYII=')
                ),
                'is_active' => true,
                'is_published' => true,
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        $departmentId = $response->json('data.id');
        $media = Media::where('department_id', $departmentId)->where('media_type', 'image')->firstOrFail();

        $this->assertSame('published', $media->status);
        $this->assertSame($media->file_path, $response->json('data.hero_image'));
        Storage::disk('public')->assertExists($media->file_path);
        $publicResponse = $this->getJson('/api/v1/public/departments/biotechnology')
            ->assertOk()
            ->assertJsonPath('data.department.name', 'Biotechnology');
        $this->assertStringContainsString($media->file_path, $publicResponse->json('data.department.hero_image'));
    }

    public function test_resubmitting_changed_settings_updates_the_existing_pending_review(): void
    {
        [$department, $admin] = $this->makeDepartmentAndAdmin('cse');
        $revisionUrl = '/api/v1/admin/revisions';

        $firstSubmission = $this->actingAsTwoFactorAdmin($admin)
            ->postJson($revisionUrl, [
                'department_id' => $department->id,
                'model_type' => 'settings',
                'title' => 'Department profile settings',
                'payload' => ['banner_text' => 'Legacy short copy', 'about_text' => 'Legacy about copy'],
                'status' => 'pending',
            ])
            ->assertCreated()
            ->assertJsonPath('data.payload.short_description', 'Legacy short copy')
            ->assertJsonPath('data.payload.description', 'Legacy about copy')
            ->assertJsonMissingPath('data.payload.banner_text')
            ->assertJsonMissingPath('data.payload.about_text');

        $updatedSubmission = $this->postJson($revisionUrl, [
            'department_id' => $department->id,
            'model_type' => 'settings',
            'title' => 'Department profile settings',
            'payload' => [
                'tagline' => 'Updated tagline',
                'short_description' => 'Shared short description',
                'description' => 'Shared department overview',
                'banner_title' => 'Legacy headline',
            ],
            'status' => 'pending',
        ])->assertOk()
            ->assertJsonPath('data.payload.tagline', 'Updated tagline')
            ->assertJsonMissingPath('data.payload.banner_title');

        $this->assertSame($firstSubmission->json('data.id'), $updatedSubmission->json('data.id'));
        $this->assertSame(1, ContentRevision::where('department_id', $department->id)->count());

        $superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'super@example.test',
            'password' => 'password',
            'role' => 'super_admin',
        ]);
        $this->actingAsTwoFactorAdmin($superAdmin)
            ->postJson("/api/v1/admin/revisions/{$firstSubmission->json('data.id')}/approve")
            ->assertOk();

        $this->assertDatabaseHas('department_settings', [
            'department_id' => $department->id,
            'tagline' => 'Updated tagline',
        ]);
        $this->assertDatabaseHas('departments', [
            'id' => $department->id,
            'short_description' => 'Shared short description',
            'description' => 'Shared department overview',
        ]);

        $this->getJson("/api/v1/public/departments/{$department->slug}")
            ->assertOk()
            ->assertJsonPath('data.department.short_description', 'Shared short description')
            ->assertJsonPath('data.department.description', 'Shared department overview');
    }

    public function test_public_department_pages_hide_expired_notices_and_return_important_notice_metadata(): void
    {
        [$department] = $this->makeDepartmentAndAdmin('cse');

        Notice::create([
            'department_id' => $department->id,
            'title' => 'Expired notice',
            'publish_date' => today()->subDays(5),
            'expiry_date' => today()->subDay(),
        ]);
        Notice::create([
            'department_id' => $department->id,
            'title' => 'Important notice',
            'publish_date' => today(),
            'expiry_date' => today(),
            'is_important' => true,
        ]);

        $this->getJson("/api/v1/public/departments/{$department->slug}")
            ->assertOk()
            ->assertJsonCount(1, 'data.notices')
            ->assertJsonPath('data.notices.0.title', 'Important notice')
            ->assertJsonPath('data.notices.0.is_important', true);

        $this->getJson("/api/v1/public/departments/{$department->slug}/notices")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Important notice');
    }

    private function makeDepartmentAndAdmin(string $slug): array
    {
        $department = Department::create([
            'name' => ucfirst($slug),
            'slug' => $slug,
            'is_active' => true,
            'is_published' => true,
        ]);
        $admin = User::create([
            'name' => 'Department Admin',
            'email' => "{$slug}@example.test",
            'password' => 'password',
            'role' => 'department_admin',
        ]);
        $admin->departments()->attach($department->id);

        return [$department, $admin];
    }

    private function actingAsTwoFactorAdmin(User $user): self
    {
        $user->forceFill(['two_factor_enabled_at' => now()])->save();

        return $this->withSession(['two_factor_verified_user_id' => $user->id])
            ->actingAs($user);
    }
}
