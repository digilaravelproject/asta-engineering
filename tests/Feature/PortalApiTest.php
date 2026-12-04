<?php

namespace Tests\Feature;

use App\Mail\ActionMail;
use App\Models\ApiToken;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\EquipmentCertificate;
use App\Models\Inspection;
use App\Models\Site;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PortalApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_inspection_filters_resolves_site_equipment_and_renders_friendly_qr_page(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'mobile-admin@example.com', 'phone' => '9111111111', 'password' => 'Password123']);
        $customer = Customer::create([
            'admin_id' => $admin->id, 'company_name' => 'Glomach Pvt Ltd', 'contact_person_name' => 'Site Owner',
            'email' => 'owner-mobile@example.com', 'mobile_number' => '9222222222', 'password' => Hash::make('Customer123'),
            'billing_address' => 'Panvel', 'is_active' => true,
        ]);
        $site = Site::create(['customer_id' => $customer->id, 'site_name' => 'Tower 6', 'full_address' => 'Godrej City, Panvel', 'is_active' => true]);
        $equipment = Equipment::create(['site_id' => $site->id, 'name' => 'Passenger Cum Material Hoist', 'equipment_code' => 'PMH-006', 'is_active' => true]);
        $inspector = Staff::create([
            'admin_id' => $admin->id, 'full_name' => 'Inspector Mobile', 'email' => 'mobile-inspector@example.com',
            'mobile_number' => '9333333333', 'employee_id' => 'MOB-1', 'role' => 'inspector',
            'password' => 'Inspector123', 'is_active' => true,
        ]);
        $plainToken = 'mobile-inspection-token';
        ApiToken::create(['staff_id' => $inspector->id, 'name' => 'test', 'token_hash' => hash('sha256', $plainToken), 'expires_at' => now()->addDay()]);
        $inspection = Inspection::create([
            'admin_id' => $admin->id, 'inspection_number' => 'AE-INSP-MOBILE', 'inspector_id' => $inspector->id,
            'site_id' => $site->id, 'equipment_id' => null, 'audit_type' => '2', 'scheduled_at' => now(),
            'status' => 'completed', 'completed_at' => now(), 'qr_token' => 'friendly-mobile-page',
            'inspection_data' => [
                'identification_fields' => ['1.1' => 'Alimak'], 'checkpoints' => ['3.1' => 'Ok'],
                'signatures' => ['inspector' => ['name' => 'Inspector Mobile', 'signature' => 'data:image/png;base64,SECRET-DATA']],
                'result' => 'FIT_FOR_USE',
            ],
        ]);
        Inspection::create([
            'admin_id' => $admin->id, 'inspection_number' => 'AE-INSP-TOMORROW', 'inspector_id' => $inspector->id,
            'site_id' => $site->id, 'audit_type' => '2', 'scheduled_at' => now()->addDay(), 'status' => 'pending',
        ]);

        $this->withToken($plainToken)->getJson('/api/inspections/assigned?today=1')
            ->assertOk()->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.equipment.equipment_code', 'PMH-006')
            ->assertJsonPath('data.data.0.site.equipments.0.equipment_code', 'PMH-006');
        $this->withToken($plainToken)->getJson('/api/assigned-sites/'.$inspection->id)
            ->assertOk()->assertJsonPath('data.equipment.id', $equipment->id);
        $this->withToken($plainToken)->postJson('/api/inspections/'.$inspection->id.'/start')
            ->assertOk()->assertJsonPath('data.inspection.status', 'in_progress')
            ->assertJsonPath('data.inspection.completed_at', null);

        $this->get('/api/inspection-verification/friendly-mobile-page')
            ->assertOk()->assertSee('Equipment identification')->assertSee('Alimak')
            ->assertDontSee('identification_fields')->assertDontSee('SECRET-DATA');
    }

    public function test_shared_api_returns_role_scoped_dashboard_sites_details_and_notifications(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'phone' => '9000000001', 'password' => 'Password123']);
        $customer = Customer::create([
            'admin_id' => $admin->id, 'company_name' => 'Tata Steel Ltd', 'contact_person_name' => 'Rahul Sharma',
            'email' => 'rahul@example.com', 'mobile_number' => '9000000002', 'password' => Hash::make('Customer123'),
            'billing_address' => 'Navi Mumbai', 'is_active' => true,
        ]);
        $otherCustomer = Customer::create([
            'admin_id' => $admin->id, 'company_name' => 'Other Ltd', 'contact_person_name' => 'Other',
            'email' => 'other@example.com', 'mobile_number' => '9000000003', 'password' => Hash::make('Customer123'),
            'billing_address' => 'Pune', 'is_active' => true,
        ]);
        $site = Site::create(['customer_id' => $customer->id, 'site_name' => 'Turbhe MIDC Plant', 'area_locality' => 'Navi Mumbai', 'is_active' => true]);
        $otherSite = Site::create(['customer_id' => $otherCustomer->id, 'site_name' => 'Private Site', 'is_active' => true]);
        $equipment = Equipment::create(['site_id' => $site->id, 'name' => 'Chain Pulley Block - 5 Ton', 'equipment_code' => 'CPB-001', 'is_active' => true]);
        EquipmentCertificate::create([
            'equipment_id' => $equipment->id, 'certificate_number' => 'RPT-2026-881', 'title' => 'Boiler Audit',
            'file_path' => 'certificates/report.pdf', 'issued_at' => today(), 'expires_at' => today()->addYear(),
        ]);
        $inspector = Staff::create([
            'admin_id' => $admin->id, 'full_name' => 'Inspector One', 'email' => 'inspector@example.com',
            'mobile_number' => '9000000004', 'employee_id' => 'INS-LOGIN', 'role' => 'inspector', 'password' => 'Inspector123', 'is_active' => true,
        ]);

        $adminLogin = $this->postJson('/api/auth/login', ['email' => 'admin@example.com', 'password' => 'Password123', 'account_type' => 'admin'])
            ->assertOk()->assertJsonPath('data.role', 'admin')->assertJsonPath('data.user.role', 'admin')
            ->assertJsonMissingPath('data.account')->assertJsonMissingPath('data.expires_in_days');
        $this->withToken($adminLogin->json('data.token'))->getJson('/api/dashboard')
            ->assertOk()->assertJsonPath('data.counts.total_sites', 2);
        $assignment = $this->withToken($adminLogin->json('data.token'))->postJson('/api/admin/inspections/assign', [
            'inspector_id' => $inspector->id, 'site_id' => $site->id, 'equipment_id' => $equipment->id,
            'audit_type' => '1',
            'scheduled_at' => now()->addHour()->toIso8601String(),
        ])->assertCreated();

        $inspectorLogin = $this->postJson('/api/auth/login', ['id' => 'INS-LOGIN', 'password' => 'Inspector123', 'account_type' => 'officer'])
            ->assertOk()->assertJsonPath('data.role', 'inspector')->assertJsonPath('data.user.role', 'inspector');
        $inspectorToken = $inspectorLogin->json('data.token');
        $this->withToken($inspectorToken)->getJson('/api/equipment-audit-types')->assertOk()
            ->assertJsonPath('data.templates.0.id', '1');
        $this->withToken($inspectorToken)->getJson('/api/inspections/today-count')->assertOk()
            ->assertJsonPath('data.todays_visit_count', 1);
        $this->withToken($inspectorToken)->getJson('/api/inspections/assigned')->assertOk()
            ->assertJsonPath('data.data.0.audit_type', '1');
        $this->withToken($inspectorToken)->postJson('/api/inspections/'.$assignment->json('data.id').'/start')
            ->assertOk()->assertJsonPath('data.inspection.status', 'in_progress')
            ->assertJsonPath('data.template.documentCode', 'ASLE-CHK-TC-01');
        $this->withToken($adminLogin->json('data.token'))->getJson('/api/admin/dashboard/counts')->assertOk()
            ->assertJsonPath('data.counts.pending', 0)
            ->assertJsonPath('data.counts.in_progress', 1)
            ->assertJsonPath('data.counts.pending_inspections', 0)
            ->assertJsonPath('data.counts.in_progress_inspections', 1)
            ->assertJsonPath('data.inspection_status.pending', 0)
            ->assertJsonPath('data.inspection_status.in_progress', 1);
        $this->withToken($inspectorToken)->getJson('/api/me')->assertOk()
            ->assertJsonPath('data.role', 'inspector')->assertJsonPath('data.user.role', 'inspector');
        $this->withToken($inspectorToken)->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('data.counts.pending_inspections', 0)
            ->assertJsonPath('data.counts.in_progress_inspections', 1)
            ->assertJsonPath('data.counts.assigned_sites', 1);
        $this->withToken($inspectorToken)->getJson('/api/admin/dashboard/counts')->assertOk()
            ->assertJsonPath('data.counts.pending', 0)
            ->assertJsonPath('data.counts.in_progress', 1)
            ->assertJsonPath('data.counts.completed', 0)
            ->assertJsonPath('data.counts.pending_inspections', 0)
            ->assertJsonPath('data.counts.in_progress_inspections', 1)
            ->assertJsonCount(1, 'data.next_visit')
            ->assertJsonPath('data.next_visit.0.status', 'in_progress')
            ->assertJsonMissingPath('data.next_visits')
            ->assertJsonCount(0, 'data.recent_reports');
        $this->withToken($inspectorToken)->getJson('/api/admin/customers')->assertOk()->assertJsonCount(2, 'data.data');
        $this->withToken($inspectorToken)->getJson('/api/admin/profile')->assertOk()
            ->assertJsonPath('data.role', 'inspector')->assertJsonPath('data.email', 'inspector@example.com');
        $this->withToken($inspectorToken)->patchJson('/api/admin/profile', [
            'name' => 'Inspector Updated', 'phone' => '+919000000044',
        ])->assertOk()->assertJsonPath('data.name', 'Inspector Updated');
        $this->withToken($inspectorToken)->patchJson('/api/admin/preferences', [
            'dark_mode' => true,
        ])->assertOk()->assertJsonPath('data.dark_mode', true);
        $this->withToken($inspectorToken)->getJson('/api/sites/assigned?q=Turbhe')->assertOk()
            ->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.pending_inspections_count', 1);
        $this->withToken($inspectorToken)->getJson('/api/sites/'.$site->id)->assertOk()
            ->assertJsonPath('data.equipments.0.equipment_code', 'CPB-001');
        $this->withToken($inspectorToken)->getJson('/api/sites/'.$otherSite->id)->assertNotFound();
        $this->withToken($inspectorToken)->getJson('/api/assigned-sites')->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $assignment->json('data.id'))
            ->assertJsonPath('data.data.0.site.customer.company_name', 'Tata Steel Ltd');
        $this->withToken($inspectorToken)->getJson('/api/assigned-sites/'.$assignment->json('data.id'))->assertOk()
            ->assertJsonPath('data.equipment.equipment_code', 'CPB-001');
        $notification = $this->withToken($inspectorToken)->getJson('/api/notifications')->assertOk()
            ->assertJsonCount(1, 'data.data');
        $this->withToken($inspectorToken)->patchJson('/api/notifications/'.$notification->json('data.data.0.id').'/read')->assertOk()
            ->assertJsonPath('data.is_read', true);
        $this->withToken($inspectorToken)->postJson('/api/inspections/'.$assignment->json('data.id').'/complete', [
            'inspection_data' => [
                'identification_fields' => [], 'checkpoints' => [], 'tests' => [],
                'additional_info' => [], 'signatures' => [], 'result' => 'FIT_FOR_USE',
            ],
        ])->assertOk()->assertJsonPath('data.status', 'completed')
            ->assertJsonCount(2, 'data.document_files')
            ->assertJsonPath('data.inspection_data.result', 'FIT_FOR_USE')
            ->assertJsonPath('data.qr_code_link', fn (string $url) => str_ends_with($url, '.png'));
        $qrToken = Inspection::findOrFail($assignment->json('data.id'))->qr_token;
        $this->getJson('/api/inspection-verification/'.$qrToken)
            ->assertOk()->assertJsonPath('data.verified', true)
            ->assertJsonPath('data.current_inspection.id', $assignment->json('data.id'))
            ->assertJsonPath('data.history_count', 1);
        $completedInspection = Inspection::findOrFail($assignment->json('data.id'));
        $this->get('/api/inspection-verification/'.$qrToken)
            ->assertRedirect($completedInspection->report_url);
        $todayInspection = Inspection::create([
            'admin_id' => $admin->id, 'inspection_number' => 'AE-INSP-TODAY-CUSTOMER',
            'inspector_id' => $inspector->id, 'site_id' => $site->id, 'equipment_id' => $equipment->id,
            'audit_type' => '1', 'scheduled_at' => today()->startOfDay()->addHour(), 'status' => 'pending',
        ]);
        $this->withToken($inspectorToken)->getJson('/api/history')->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.status', 'completed');
        $this->withToken($inspectorToken)->getJson('/api/history?equipment_id='.$equipment->id.'&per_page=15&page=1')->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.equipment_id', $equipment->id);
        $this->withToken($inspectorToken)->getJson('/api/inspections/completed')->assertOk()
            ->assertJsonCount(1, 'data.data');

        $userLogin = $this->postJson('/api/auth/login', ['email' => 'rahul@example.com', 'password' => 'Customer123', 'account_type' => 'customer'])
            ->assertOk()->assertJsonPath('data.role', 'customer')->assertJsonPath('data.user.role', 'customer');
        $userToken = $userLogin->json('data.token');
        $this->withToken($adminLogin->json('data.token'))->getJson('/api/admin/sites?customer_id='.$customer->id)
            ->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.id', $site->id);
        $this->withToken($adminLogin->json('data.token'))->getJson('/api/admin/equipment?site_id='.$site->id)
            ->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.id', $equipment->id);
        $this->withToken($userToken)->getJson('/api/customer/equipment')
            ->assertOk()->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.site.id', $site->id)
            ->assertJsonPath('data.data.0.audit_reports_count', 1);
        $this->withToken($userToken)->getJson('/api/customer/equipment/'.$equipment->id)
            ->assertOk()->assertJsonPath('data.equipment_code', 'CPB-001');
        $this->withToken($userToken)->getJson('/api/customer/equipment/'.$equipment->id.'/reports')
            ->assertOk()->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $assignment->json('data.id'))
            ->assertJsonPath('data.data.0.inspection_number', $assignment->json('data.inspection_number'))
            ->assertJsonPath('data.data.0.equipment.id', $equipment->id)
            ->assertJsonMissingPath('data.data.0.report_id');
        $this->withToken($userToken)->getJson('/api/customer/reports/inspection-'.$assignment->json('data.id'))
            ->assertOk()->assertJsonPath('data.inspection.equipment.id', $equipment->id)
            ->assertJsonPath('data.qr_code_link', fn (string $url) => str_ends_with($url, '.png'))
            ->assertJsonPath('data.qr_verification_link', fn (string $url) => str_contains($url, '/api/inspection-verification/'));
        $this->withToken($userToken)->getJson('/api/customer/reports/certificate-'.EquipmentCertificate::first()->id)
            ->assertOk()->assertJsonPath('data.certificate.equipment.id', $equipment->id);
        $this->withToken($userToken)->getJson('/api/support')
            ->assertOk()->assertJsonPath('data.title', 'Aastha Safe Link Engineering Support')
            ->assertJsonPath('data.phone_number', '9920904473')
            ->assertJsonPath('data.is_active', true);
        $this->withToken($inspectorToken)->getJson('/api/customer/equipment')->assertForbidden();
        $this->withToken($userToken)->getJson('/api/admin/profile')->assertOk()
            ->assertJsonPath('data.role', 'customer')->assertJsonPath('data.email', 'rahul@example.com');
        $this->withToken($userToken)->getJson('/api/admin/customers')->assertOk()->assertJsonCount(2, 'data.data');
        $this->withToken($userToken)->getJson('/api/sites/assigned')->assertOk()->assertJsonCount(1, 'data.data');
        $this->withToken($userToken)->getJson('/api/sites/'.$site->id)->assertOk();
        $this->withToken($userToken)->getJson('/api/sites/'.$otherSite->id)->assertNotFound();
        $this->withToken($userToken)->getJson('/api/my-sites')->assertOk()
            ->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.site_name', 'Turbhe MIDC Plant');
        $this->withToken($userToken)->getJson('/api/my-sites/'.$site->id)->assertOk()
            ->assertJsonPath('data.equipments.0.equipment_code', 'CPB-001');
        $this->withToken($userToken)->getJson('/api/admin/dashboard/counts')->assertOk()
            ->assertJsonPath('data.counts.total_sites', 1)
            ->assertJsonPath('data.counts.total_equipment', 1)
            ->assertJsonPath('data.upcoming_inspections.0.id', $todayInspection->id)
            ->assertJsonPath('data.recent_reports.0.id', $assignment->json('data.id'))
            ->assertJsonPath('data.recent_reports.0.inspection_number', $assignment->json('data.inspection_number'))
            ->assertJsonPath('data.recent_reports.0.status', 'completed');
        $this->withToken($userToken)->getJson('/api/assigned-sites')->assertOk();
        $this->withToken($adminLogin->json('data.token'))->getJson('/api/my-sites')->assertOk()
            ->assertJsonCount(2, 'data.data');

        $this->withToken($adminLogin->json('data.token'))->getJson('/api/admin/customers/'.$customer->id.'/sites')->assertOk()
            ->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.equipments.0.equipment_code', 'CPB-001');
    }

    public function test_transactional_email_uses_the_branded_responsive_template(): void
    {
        $html = (new ActionMail('Certificate Generated', "Hello Rahul,\n\nYour certificate is ready.", 'certificates/test.pdf', 'certificate.pdf'))->render();

        $this->assertStringContainsString('Astha Engineering', $html);
        $this->assertStringContainsString('Inspection &amp; Safety', $html);
        $this->assertStringContainsString('Document attached', $html);
        $this->assertStringContainsString('@media only screen and (max-width: 620px)', $html);
    }

    public function test_history_equipment_filter_and_role_dashboard_counts_are_correctly_scoped(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'counts-admin@example.com', 'phone' => '9444444401', 'password' => 'Password123']);
        $otherAdmin = User::create(['name' => 'Other Admin', 'email' => 'other-counts-admin@example.com', 'phone' => '9444444402', 'password' => 'Password123']);
        $customer = Customer::create([
            'admin_id' => $admin->id, 'company_name' => 'Count Customer', 'contact_person_name' => 'Owner',
            'email' => 'counts-customer@example.com', 'mobile_number' => '9444444403', 'password' => Hash::make('Customer123'),
            'billing_address' => 'Mumbai', 'is_active' => true,
        ]);
        $otherCustomer = Customer::create([
            'admin_id' => $otherAdmin->id, 'company_name' => 'Other Customer', 'contact_person_name' => 'Owner',
            'email' => 'other-counts-customer@example.com', 'mobile_number' => '9444444404', 'password' => Hash::make('Customer123'),
            'billing_address' => 'Pune', 'is_active' => true,
        ]);
        $site = Site::create(['customer_id' => $customer->id, 'site_name' => 'Active Assignment Site', 'is_active' => true]);
        $completedOnlySite = Site::create(['customer_id' => $customer->id, 'site_name' => 'Completed Only Site', 'is_active' => true]);
        $otherSite = Site::create(['customer_id' => $otherCustomer->id, 'site_name' => 'Other Admin Site', 'is_active' => true]);
        $operational = Equipment::create(['site_id' => $site->id, 'name' => 'Operational Crane', 'equipment_code' => 'COUNT-OP', 'condition_status' => 'operational', 'is_active' => true]);
        $maintenance = Equipment::create(['site_id' => $site->id, 'name' => 'Maintenance Crane', 'equipment_code' => 'COUNT-MAINT', 'condition_status' => 'maintenance', 'is_active' => true]);
        $critical = Equipment::create(['site_id' => $completedOnlySite->id, 'name' => 'Critical Crane', 'equipment_code' => 'COUNT-CRIT', 'condition_status' => 'critical', 'is_active' => true]);
        Equipment::create(['site_id' => $otherSite->id, 'name' => 'Other Crane', 'equipment_code' => 'COUNT-OTHER', 'condition_status' => 'operational', 'is_active' => true]);
        $inspector = Staff::create([
            'admin_id' => $admin->id, 'full_name' => 'Count Inspector', 'email' => 'counts-inspector@example.com',
            'mobile_number' => '9444444405', 'employee_id' => 'COUNT-INS', 'role' => 'inspector',
            'password' => Hash::make('Inspector123'), 'is_active' => true,
        ]);

        Inspection::create([
            'admin_id' => $admin->id, 'inspection_number' => 'COUNT-PENDING', 'inspector_id' => $inspector->id,
            'site_id' => $site->id, 'equipment_id' => $maintenance->id, 'audit_type' => '1',
            'scheduled_at' => now()->addDay(), 'status' => 'pending',
        ]);
        Inspection::create([
            'admin_id' => $admin->id, 'inspection_number' => 'COUNT-IN-PROGRESS', 'inspector_id' => $inspector->id,
            'site_id' => $site->id, 'equipment_id' => $maintenance->id, 'audit_type' => '1',
            'scheduled_at' => now()->subDay(), 'started_at' => now()->subDay(), 'status' => 'in_progress',
        ]);
        Inspection::create([
            'admin_id' => $admin->id, 'inspection_number' => 'COUNT-COMPLETE-1', 'inspector_id' => $inspector->id,
            'site_id' => $site->id, 'equipment_id' => $operational->id, 'audit_type' => '1',
            'scheduled_at' => now()->subDays(2), 'status' => 'completed', 'completed_at' => now()->subDay(),
        ]);
        Inspection::create([
            'admin_id' => $admin->id, 'inspection_number' => 'COUNT-COMPLETE-2', 'inspector_id' => $inspector->id,
            'site_id' => $completedOnlySite->id, 'equipment_id' => $critical->id, 'audit_type' => '1',
            'scheduled_at' => now()->subDays(3), 'status' => 'completed', 'completed_at' => now()->subDays(2),
        ]);

        $adminToken = 'counts-admin-token';
        $customerToken = 'counts-customer-token';
        $inspectorToken = 'counts-inspector-token';
        ApiToken::create(['user_id' => $admin->id, 'name' => 'test', 'token_hash' => hash('sha256', $adminToken), 'expires_at' => now()->addDay()]);
        ApiToken::create(['customer_id' => $customer->id, 'name' => 'test', 'token_hash' => hash('sha256', $customerToken), 'expires_at' => now()->addDay()]);
        ApiToken::create(['staff_id' => $inspector->id, 'name' => 'test', 'token_hash' => hash('sha256', $inspectorToken), 'expires_at' => now()->addDay()]);

        $this->withToken($adminToken)->getJson('/api/admin/dashboard/counts')->assertOk()
            ->assertJsonPath('data.counts.total_equipment', 3)
            ->assertJsonPath('data.counts.equipment_audited', 2)
            ->assertJsonPath('data.counts.inspections', 4)
            ->assertJsonPath('data.counts.pending', 1)
            ->assertJsonPath('data.counts.in_progress', 1)
            ->assertJsonPath('data.counts.pending_inspections', 1)
            ->assertJsonPath('data.counts.in_progress_inspections', 1)
            ->assertJsonPath('data.counts.completed_inspections', 2)
            ->assertJsonPath('data.counts.critical_equipment_alerts', 1)
            ->assertJsonPath('data.inspection_status.total', 4)
            ->assertJsonPath('data.inspection_status.pending', 1)
            ->assertJsonPath('data.inspection_status.in_progress', 1);
        $this->withToken($customerToken)->getJson('/api/admin/dashboard/counts')->assertOk()
            ->assertJsonPath('data.counts.total_equipment', 3)
            ->assertJsonPath('data.counts.operational_equipment', 1)
            ->assertJsonPath('data.counts.maintenance_equipment', 1)
            ->assertJsonPath('data.counts.critical_equipment_alerts', 1)
            ->assertJsonCount(2, 'data.recent_reports')
            ->assertJsonPath('data.recent_reports.0.inspection_number', 'COUNT-COMPLETE-1');
        $this->withToken($inspectorToken)->getJson('/api/admin/dashboard/counts')->assertOk()
            ->assertJsonPath('data.counts.pending_inspections', 1)
            ->assertJsonPath('data.counts.in_progress_inspections', 1)
            ->assertJsonPath('data.counts.completed_inspections', 2)
            ->assertJsonPath('data.counts.assigned_sites', 2)
            ->assertJsonPath('data.counts.completed_this_month', 2)
            ->assertJsonCount(2, 'data.next_visit')
            ->assertJsonPath('data.next_visit.0.inspection_number', 'COUNT-IN-PROGRESS')
            ->assertJsonPath('data.next_visit.1.inspection_number', 'COUNT-PENDING')
            ->assertJsonMissingPath('data.next_visits')
            ->assertJsonCount(2, 'data.recent_reports')
            ->assertJsonPath('data.recent_reports.0.inspection_number', 'COUNT-COMPLETE-1');

        $this->withToken($inspectorToken)->getJson('/api/history?equipment_id='.$critical->id.'&per_page=15&page=1')->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.equipment_id', $critical->id);
        $this->withToken($inspectorToken)->getJson('/api/history?per_page=15&page=1')->assertOk()
            ->assertJsonCount(2, 'data.data');
    }
}
