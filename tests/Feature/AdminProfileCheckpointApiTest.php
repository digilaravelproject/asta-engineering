<?php

namespace Tests\Feature;

use App\Mail\ActionMail;
use App\Models\Checkpoint;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminProfileCheckpointApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_admin_can_view_and_update_profile_and_preferences(): void
    {
        Storage::fake('public');
        $token = $this->signup('admin@example.com', '9000000020');

        $this->withToken($token)->getJson('/api/admin/profile')
            ->assertOk()
            ->assertJsonPath('data.email', 'admin@example.com')
            ->assertJsonPath('data.preferences.language', 'en-US')
            ->assertJsonPath('data.preferences.push_notifications', true)
            ->assertJsonPath('data.preferences.biometric_lock', false)
            ->assertJsonPath('data.preferences.dark_mode', false);

        $firstUpdate = $this->withToken($token)->patch('/api/admin/profile', [
            'name' => 'Vikramaditya Deshmukh',
            'email' => 'vikram@example.com',
            'phone' => '+91 98200 12345',
            'profile_image' => UploadedFile::fake()->image('first-avatar.jpg'),
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('data.name', 'Vikramaditya Deshmukh')
            ->assertJsonPath('data.email', 'vikram@example.com')
            ->assertJsonPath('data.phone', '+919820012345');

        $firstPath = $firstUpdate->json('data.profile_image_path');
        Storage::disk('public')->assertExists($firstPath);

        $this->withToken($token)->patchJson('/api/admin/preferences', [
            'push_notifications' => false,
            'biometric_lock' => true,
            'dark_mode' => true,
        ])->assertOk()
            ->assertJsonPath('data.push_notifications', false)
            ->assertJsonPath('data.biometric_lock', true)
            ->assertJsonPath('data.dark_mode', true);

        $secondUpdate = $this->withToken($token)->patch('/api/admin/profile', [
            'profile_image' => UploadedFile::fake()->image('second-avatar.jpg'),
        ], ['Accept' => 'application/json'])->assertOk();

        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($secondUpdate->json('data.profile_image_path'));

        $this->assertDatabaseHas(User::class, [
            'email' => 'vikram@example.com',
            'phone' => '+919820012345',
            'push_notifications' => false,
            'biometric_lock' => true,
            'dark_mode' => true,
        ]);
    }

    public function test_admin_can_update_password_and_other_sessions_are_revoked(): void
    {
        $currentToken = $this->signup('admin@example.com', '9000000024');
        $otherToken = $this->postJson('/api/admin/auth/login', [
            'email' => 'admin@example.com',
            'password' => 'Password123',
        ])->assertOk()->json('data.token');

        $this->withToken($currentToken)->patchJson('/api/admin/password', [
            'current_password' => 'WrongPassword123',
            'new_password' => 'NewPassword123',
            'new_password_confirmation' => 'NewPassword123',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');

        $this->withToken($currentToken)->patchJson('/api/admin/password', [
            'current_password' => 'Password123',
            'new_password' => 'NewPassword123',
            'new_password_confirmation' => 'NewPassword123',
        ])->assertOk()
            ->assertJsonPath('success', true);

        $this->withToken($currentToken)->getJson('/api/admin/profile')->assertOk();
        $this->withToken($otherToken)->getJson('/api/admin/profile')->assertUnauthorized();
        $this->postJson('/api/admin/auth/login', [
            'email' => 'admin@example.com',
            'password' => 'Password123',
        ])->assertUnauthorized();
        $this->postJson('/api/admin/auth/login', [
            'email' => 'admin@example.com',
            'password' => 'NewPassword123',
        ])->assertOk();

        Mail::assertSent(ActionMail::class, fn (ActionMail $mail): bool => $mail->hasTo('admin@example.com') && $mail->subjectLine === 'Password Updated Successfully');
    }

    public function test_admin_can_search_list_and_manage_only_their_checkpoints(): void
    {
        $firstToken = $this->signup('first@example.com', '9000000021');
        $secondToken = $this->signup('second@example.com', '9000000022');

        $created = $this->withToken($firstToken)->postJson('/api/admin/checkpoints', [
            'name' => 'Visual Inspection of Wire Ropes',
            'equipment_category' => 'Lifting Tools',
            'input_type' => 'radio',
            'is_mandatory' => true,
            'requires_failure_photo' => true,
        ])->assertCreated()
            ->assertJsonPath('data.checkpoint_code', 'CHK-001')
            ->assertJsonPath('data.is_mandatory', true);
        $checkpointId = $created->json('data.id');

        $this->withToken($firstToken)->getJson('/api/admin/checkpoints')
            ->assertOk()->assertJsonPath('data.data.0.id', $checkpointId);
        $this->withToken($firstToken)->getJson('/api/admin/checkpoints/search?q=CHK-001')
            ->assertOk()->assertJsonPath('data.data.0.id', $checkpointId);
        $this->withToken($firstToken)->getJson('/api/admin/checkpoints/search?q=Wire')
            ->assertOk()->assertJsonPath('data.data.0.id', $checkpointId);
        $this->withToken($firstToken)->getJson('/api/admin/checkpoints/'.$checkpointId)
            ->assertOk()->assertJsonPath('data.equipment_category', 'Lifting Tools');
        $this->withToken($firstToken)->patchJson('/api/admin/checkpoints/'.$checkpointId, [
            'name' => 'Updated Wire Rope Inspection',
            'input_type' => 'text',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Updated Wire Rope Inspection')
            ->assertJsonPath('data.input_type', 'text');

        $this->withToken($secondToken)->getJson('/api/admin/checkpoints/'.$checkpointId)->assertNotFound();
        $this->withToken($secondToken)->patchJson('/api/admin/checkpoints/'.$checkpointId, ['name' => 'Stolen'])->assertNotFound();
        $this->withToken($secondToken)->deleteJson('/api/admin/checkpoints/'.$checkpointId)->assertNotFound();

        $this->withToken($firstToken)->deleteJson('/api/admin/checkpoints/'.$checkpointId)->assertOk();
        $this->assertDatabaseMissing(Checkpoint::class, ['id' => $checkpointId]);
    }

    public function test_logout_revokes_only_the_current_token(): void
    {
        $firstToken = $this->signup('admin@example.com', '9000000023');
        $secondToken = $this->postJson('/api/admin/auth/login', [
            'login' => 'admin@example.com',
            'password' => 'Password123',
        ])->assertOk()->json('data.token');

        $this->withToken($firstToken)->postJson('/api/admin/auth/logout')->assertOk();
        $this->withToken($firstToken)->getJson('/api/admin/profile')->assertUnauthorized();
        $this->withToken($secondToken)->getJson('/api/admin/profile')->assertOk();
    }

    private function signup(string $email, string $phone): string
    {
        return $this->postJson('/api/admin/auth/signup', [
            'name' => 'Asta Admin',
            'enterprise_name' => 'ASTA Engineering Pvt Ltd',
            'employee_license_code' => 'LIC-'.substr(hash('sha256', $email), 0, 12),
            'email' => $email,
            'phone' => $phone,
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
            'terms_accepted' => true,
        ])->assertCreated()->json('data.token');
    }
}
