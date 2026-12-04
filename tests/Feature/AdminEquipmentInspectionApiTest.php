<?php

namespace Tests\Feature;

use App\Mail\ActionMail;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\Inspection;
use App\Models\Site;
use App\Models\Staff;
use App\Models\State;
use App\Services\InspectionReportPdfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminEquipmentInspectionApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_passenger_hoist_completion_generates_checklist_and_form_eleven(): void
    {
        Storage::fake('public');
        $customer = new Customer(['company_name' => 'Glomach Pvt Ltd']);
        $site = new Site(['site_name' => 'Tower 6', 'full_address' => 'Godrej City, Panvel']);
        $site->setRelation('customer', $customer);
        $equipment = new Equipment(['name' => 'Passenger Cum Material Hoist']);
        $staff = new Staff(['full_name' => 'A K Sharma']);
        $inspection = new Inspection([
            'inspection_number' => 'AE-INSP-0099',
            'audit_type' => '2',
            'completed_at' => now(),
            'inspection_data' => ['identification_fields' => [], 'checkpoints' => [], 'result' => 'FIT_FOR_USE'],
        ]);
        $inspection->setRelation('site', $site);
        $inspection->setRelation('equipment', $equipment);
        $inspection->setRelation('inspector', $staff);

        $report = InspectionReportPdfService::generate($inspection, 'AE-RPT-2026-0099');

        $this->assertCount(2, $report['documents']);
        $this->assertSame('inspection_checklist', $report['documents'][0]['type']);
        $this->assertSame('form_11_certificate', $report['documents'][1]['type']);
        $this->assertSame($report['documents'][1]['path'], $report['path']);
        $formEleven = Storage::disk('public')->get($report['path']);
        $this->assertStringContainsString('FORM 11', $formEleven);
        $this->assertStringContainsString('AE-RPT-2026-0099', $formEleven);
        $this->assertStringContainsString('/Logo', $formEleven);
        $this->assertStringContainsString('/Stamp', $formEleven);
        $this->assertStringContainsString('/Signature', $formEleven);
        Storage::disk('public')->assertExists($report['documents'][0]['path']);
        Storage::disk('public')->assertExists($report['documents'][1]['path']);
    }

    public function test_complete_admin_equipment_inspection_and_report_flow(): void
    {
        Mail::fake();
        Storage::fake('public');

        $signup = $this->postJson('/api/admin/auth/signup', [
            'name' => 'Admin', 'enterprise_name' => 'ASTA', 'employee_license_code' => 'ADM-100',
            'email' => 'admin@example.com', 'phone' => '9000010000', 'password' => 'Password123',
            'password_confirmation' => 'Password123', 'terms_accepted' => true,
        ])->assertCreated();
        $token = $signup->json('data.token');

        $customer = $this->withToken($token)->postJson('/api/admin/customers', [
            'company_name' => 'LTP', 'contact_person_name' => 'Site Owner', 'email' => 'owner@example.com',
            'mobile_number' => '9000010001', 'billing_address' => 'Kanpur',
        ])->assertCreated();
        $site = $this->withToken($token)->postJson('/api/admin/sites', [
            'customer_id' => $customer->json('data.id'), 'site_name' => 'Kanpur South',
            'state_id' => State::where('name', 'Uttar Pradesh')->value('id'),
            'full_address' => 'Kanpur South, Uttar Pradesh', 'email' => 'plant@example.com',
        ])->assertCreated();

        $equipment = $this->withToken($token)->postJson('/api/admin/equipment', [
            'site_id' => $site->json('data.id'), 'name' => 'Tower Crane', 'model' => 'TC-10',
            'serial_number' => 'SN-100', 'manufacturer' => 'ACE',
        ])->assertCreated()->assertJsonPath('data.equipment_code', 'AE-EQ-0001');
        $equipmentId = $equipment->json('data.id');
        Mail::assertSent(ActionMail::class, fn (ActionMail $mail) => $mail->hasTo('plant@example.com') && $mail->subjectLine === 'Equipment Certificate Generated');

        $this->withToken($token)->getJson('/api/admin/equipment?condition_status=operational')
            ->assertOk()->assertJsonPath('data.data.0.id', $equipmentId);
        $this->withToken($token)->getJson('/api/admin/equipment/'.$equipmentId)->assertOk();
        $this->withToken($token)->patchJson('/api/admin/equipment/'.$equipmentId, ['model' => 'TC-11'])
            ->assertOk()->assertJsonPath('data.model', 'TC-11');
        Mail::assertSent(ActionMail::class, fn (ActionMail $mail) => $mail->hasTo('plant@example.com') && $mail->subjectLine === 'Equipment Details Updated');

        $staff = $this->withToken($token)->postJson('/api/admin/staff', [
            'full_name' => 'Rohan Inspector', 'email' => 'rohan@example.com', 'mobile_number' => '9000010002',
            'employee_id' => 'EMP2', 'role' => 'inspector', 'status' => 'active',
        ])->assertCreated();

        $assignment = $this->withToken($token)->postJson('/api/admin/inspections/assign', [
            'audit_type' => '1', 'customer_id' => $customer->json('data.id'),
            'site_id' => $site->json('data.id'), 'equipment_id' => $equipmentId,
            'inspector_id' => $staff->json('data.id'), 'scheduled_at' => now()->addDays(2)->toDateTimeString(),
            'notes' => 'Annual inspection',
        ])->assertCreated()
            ->assertJsonPath('data.inspection_number', 'AE-INSP-0001')
            ->assertJsonPath('data.equipment_id', $equipmentId)
            ->assertJsonPath('data.equipment.id', $equipmentId);
        $inspectionId = $assignment->json('data.id');
        $this->assertDatabaseHas('inspections', [
            'id' => $inspectionId,
            'equipment_id' => $equipmentId,
        ]);

        $this->withToken($token)->getJson('/api/admin/equipment/'.$equipmentId.'/inspection-history')
            ->assertOk()->assertJsonPath('data.data.0.id', $inspectionId);
        $this->withToken($token)->getJson('/api/admin/inspections/'.$inspectionId)->assertOk();
        $this->withToken($token)->patchJson('/api/admin/inspections/'.$inspectionId.'/reschedule', [
            'scheduled_at' => now()->addDays(5)->toDateTimeString(), 'reason' => 'Plant maintenance shutdown',
            'remarks' => 'Coordinate with plant owner',
        ])->assertOk();
        Mail::assertSent(ActionMail::class, fn (ActionMail $mail) => $mail->hasTo('rohan@example.com') && $mail->subjectLine === 'Inspection Visit Rescheduled');

        $this->withToken($token)->patchJson('/api/inspections/'.$inspectionId.'/status', [
            'status' => 'completed', 'condition_status' => 'operational',
            'observations' => 'All safety parameters passed.', 'compliance_status' => 'approved',
        ])->assertOk()->assertJsonPath('data.report_number', 'AE-RPT-'.now()->format('Y').'-0001')
            ->assertJsonPath('data.report_url', fn (string $url) => str_ends_with($url, '.pdf'))
            ->assertJsonPath('data.qr_code_link', fn (string $url) => str_ends_with($url, '.png'))
            ->assertJsonPath('data.qr_verification_link', fn (string $url) => str_contains($url, '/api/inspection-verification/'));

        $inspection = Inspection::findOrFail($inspectionId);
        Storage::disk('public')->assertExists($inspection->report_path);
        Storage::disk('public')->assertExists($inspection->qr_code_path);
        $this->assertNotNull($inspection->qr_token);
        $this->assertSame('89504e47', bin2hex(substr(Storage::disk('public')->get($inspection->qr_code_path), 0, 4)));
        $this->withToken($token)->getJson('/api/admin/inspection-reports')->assertOk()
            ->assertJsonPath('data.data.0.report_url', $inspection->report_url);
        $this->withToken($token)->getJson('/api/admin/inspection-reports/'.$inspectionId)->assertOk()
            ->assertJsonPath('data.report_url', $inspection->report_url);

        $this->withToken($token)->patchJson('/api/admin/sites/'.$site->json('data.id').'/status', ['status' => 'inactive'])
            ->assertOk()->assertJsonPath('data.is_active', false);

        $this->withToken($token)->deleteJson('/api/admin/equipment/'.$equipmentId)->assertOk();
    }
}
