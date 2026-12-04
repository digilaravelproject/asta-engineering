<?php

namespace Tests\Feature;

use App\Models\AdminNotification;
use App\Models\ApiToken;
use App\Models\Customer;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationStaticPageApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_notifications_include_tenant_wide_and_logged_in_role_records_only(): void
    {
        $admin = User::create([
            'name' => 'Notification Admin', 'email' => 'notification-admin@example.com',
            'phone' => '9555555501', 'password' => 'Password123',
        ]);
        $inspector = Staff::create([
            'admin_id' => $admin->id, 'full_name' => 'Inspector One', 'email' => 'notification-inspector@example.com',
            'mobile_number' => '9555555502', 'employee_id' => 'NOTIFY-1', 'role' => 'inspector',
            'password' => 'Password123', 'is_active' => true,
        ]);
        $otherInspector = Staff::create([
            'admin_id' => $admin->id, 'full_name' => 'Inspector Two', 'email' => 'other-notification-inspector@example.com',
            'mobile_number' => '9555555503', 'employee_id' => 'NOTIFY-2', 'role' => 'inspector',
            'password' => 'Password123', 'is_active' => true,
        ]);
        $customer = Customer::create([
            'admin_id' => $admin->id, 'company_name' => 'Notification Customer', 'contact_person_name' => 'Owner',
            'email' => 'notification-customer@example.com', 'mobile_number' => '9555555504',
            'password' => 'Password123', 'billing_address' => 'Mumbai', 'is_active' => true,
        ]);

        AdminNotification::create([
            'admin_id' => $admin->id, 'type' => 'general', 'title' => 'General Update',
            'message' => 'Visible to every role in this account.',
        ]);
        AdminNotification::create([
            'admin_id' => $admin->id, 'staff_id' => $inspector->id, 'type' => 'inspection_assigned',
            'title' => 'Your Inspection', 'message' => 'Visible to the selected inspector.',
        ]);
        AdminNotification::create([
            'admin_id' => $admin->id, 'staff_id' => $otherInspector->id, 'type' => 'inspection_assigned',
            'title' => 'Other Inspection', 'message' => 'Not visible to the logged-in inspector.',
        ]);
        AdminNotification::create([
            'admin_id' => $admin->id, 'customer_id' => $customer->id, 'type' => 'customer_update',
            'title' => 'Customer Update', 'message' => 'Visible to the selected customer.',
        ]);

        $adminToken = 'role-notification-admin';
        $inspectorToken = 'role-notification-inspector';
        $customerToken = 'role-notification-customer';
        ApiToken::create(['user_id' => $admin->id, 'name' => 'test', 'token_hash' => hash('sha256', $adminToken), 'expires_at' => now()->addDay()]);
        ApiToken::create(['staff_id' => $inspector->id, 'name' => 'test', 'token_hash' => hash('sha256', $inspectorToken), 'expires_at' => now()->addDay()]);
        ApiToken::create(['customer_id' => $customer->id, 'name' => 'test', 'token_hash' => hash('sha256', $customerToken), 'expires_at' => now()->addDay()]);

        $this->withToken($adminToken)->getJson('/api/admin/notifications')->assertOk()
            ->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.title', 'General Update');
        $this->withToken($inspectorToken)->getJson('/api/admin/notifications')->assertOk()
            ->assertJsonCount(2, 'data.data')
            ->assertJsonFragment(['title' => 'General Update'])
            ->assertJsonFragment(['title' => 'Your Inspection'])
            ->assertJsonMissing(['title' => 'Other Inspection'])
            ->assertJsonMissing(['title' => 'Customer Update']);
        $this->withToken($customerToken)->getJson('/api/admin/notifications')->assertOk()
            ->assertJsonCount(2, 'data.data')
            ->assertJsonFragment(['title' => 'General Update'])
            ->assertJsonFragment(['title' => 'Customer Update'])
            ->assertJsonMissing(['title' => 'Your Inspection']);
    }

    public function test_static_pages_are_seeded_and_available_without_authentication(): void
    {
        $this->assertDatabaseHas('static_pages', ['slug' => 'privacy_policy', 'is_active' => true]);
        $this->assertDatabaseHas('static_pages', ['slug' => 'contact_us', 'is_active' => true]);

        $this->getJson('/api/static-pages')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.slug', 'privacy_policy')
            ->assertJsonPath('data.1.slug', 'contact_us');
        $this->getJson('/api/static-pages/privacy_policy')->assertOk()
            ->assertJsonPath('data.title', 'Privacy Policy');
        $this->getJson('/api/static-pages/contact_us')->assertOk()
            ->assertJsonPath('data.title', 'Contact Us')
            ->assertJsonPath('data.content', fn (string $content) => str_contains($content, '9920904473'));
        $this->getJson('/api/static-pages/missing-page')->assertNotFound();
    }
}
