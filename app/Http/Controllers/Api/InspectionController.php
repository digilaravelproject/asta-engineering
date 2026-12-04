<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\ActionMail;
use App\Models\AdminNotification;
use App\Models\Equipment;
use App\Models\Inspection;
use App\Models\Site;
use App\Models\Staff;
use App\Services\AuditTemplateService;
use App\Services\InspectionQrCodeService;
use App\Services\InspectionReportPdfService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

class InspectionController extends Controller
{
    public function store(Request $request, AuditTemplateService $templates): JsonResponse
    {
        $adminId = (int) $request->attributes->get('admin_id');
        $validated = $request->validate([
            'inspector_id' => ['required', 'integer', 'exists:staff,id'],
            'site_id' => ['required', 'integer', 'exists:sites,id'],
            'equipment_id' => ['nullable', 'integer', 'exists:equipments,id'],
            'customer_id' => ['sometimes', 'integer', 'exists:customers,id'],
            'audit_type' => ['required', 'string', Rule::in($templates->ids())],
            'scheduled_at' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $inspector = Staff::where('admin_id', $adminId)->where('role', 'inspector')->where('is_active', true)->findOrFail($validated['inspector_id']);
        $site = Site::whereHas('customer', fn ($query) => $query->where('admin_id', $adminId))->findOrFail($validated['site_id']);
        if (isset($validated['customer_id']) && (int) $validated['customer_id'] !== $site->customer_id) {
            abort(422, 'The selected site does not belong to the selected customer.');
        }
        $equipment = isset($validated['equipment_id'])
            ? Equipment::where('site_id', $site->id)->findOrFail($validated['equipment_id'])
            : null;

        unset($validated['customer_id']);
        $inspection = DB::transaction(function () use ($validated, $adminId, $equipment): Inspection {
            $inspection = new Inspection($validated + ['admin_id' => $adminId, 'status' => 'pending']);
            if ($equipment) {
                $inspection->equipment()->associate($equipment);
            }
            $inspection->save();
            $inspection->update(['inspection_number' => 'AE-INSP-'.str_pad((string) $inspection->id, 4, '0', STR_PAD_LEFT)]);

            return $inspection->refresh();
        });
        AdminNotification::create([
            'admin_id' => $adminId,
            'staff_id' => $inspector->id,
            'type' => 'inspection_assigned',
            'title' => 'Inspection Assigned',
            'message' => "You have an inspection at {$site->site_name} due ".$inspection->scheduled_at->format('d M Y, h:i A').'.',
            'entity_type' => 'inspection',
            'entity_id' => $inspection->id,
            'data' => ['site_id' => $site->id, 'equipment_id' => $inspection->equipment_id],
        ]);

        return response()->json(['success' => true, 'message' => 'Inspection assigned successfully.', 'data' => $inspection->load(['inspector', 'site.customer', 'equipment'])], 201);
    }

    public function history(Request $request, int $equipment): JsonResponse
    {
        $request->validate([
            'status' => ['sometimes', Rule::in(['pending', 'in_progress', 'completed', 'cancelled'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $record = Equipment::whereHas('site.customer', fn (Builder $query) => $query->where('admin_id', $request->attributes->get('admin_id')))
            ->findOrFail($equipment);
        $history = $record->inspections()
            ->when($request->filled('status'), fn (Builder $query) => $query->where('status', $request->input('status')))
            ->with(['inspector', 'site.customer', 'equipment'])
            ->latest('scheduled_at')
            ->paginate($request->integer('per_page', 15));

        return response()->json(['success' => true, 'data' => $history]);
    }

    public function show(Request $request, int $inspection): JsonResponse
    {
        $record = $this->baseQuery($request)
            ->with(['inspector', 'site.customer', 'site.state', 'equipment'])
            ->findOrFail($inspection);

        return response()->json(['success' => true, 'data' => $record]);
    }

    public function reschedule(Request $request, int $inspection): JsonResponse
    {
        $validated = $request->validate([
            'scheduled_at' => ['required', 'date', 'after:now'],
            'reason' => ['required', 'string', 'max:1000'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ]);
        $record = $this->baseQuery($request)->with(['inspector', 'site.customer', 'equipment'])->findOrFail($inspection);
        abort_if($record->status === 'completed', 422, 'A completed inspection cannot be rescheduled.');

        $record->update([
            'scheduled_at' => $validated['scheduled_at'],
            'reschedule_reason' => $validated['reason'],
            'reschedule_remarks' => $validated['remarks'] ?? null,
            'rescheduled_at' => now(),
            'status' => 'pending',
        ]);

        Mail::to($record->inspector->email)->send(new ActionMail(
            'Inspection Visit Rescheduled',
            "Hello {$record->inspector->full_name},\n\nInspection {$record->inspection_number} for ".($record->equipment?->name ?: $record->site->site_name).' has been rescheduled to '.$record->scheduled_at->format('d M Y, h:i A').".\n\nReason: {$record->reschedule_reason}\nRemarks: ".($record->reschedule_remarks ?: '-'),
        ));

        AdminNotification::create([
            'admin_id' => $record->admin_id,
            'staff_id' => $record->inspector_id,
            'type' => 'inspection_rescheduled',
            'title' => 'Inspection Rescheduled',
            'message' => "Inspection {$record->inspection_number} is now scheduled for ".$record->scheduled_at->format('d M Y, h:i A').'.',
            'entity_type' => 'inspection',
            'entity_id' => $record->id,
            'data' => ['scheduled_at' => $record->scheduled_at->toIso8601String(), 'reason' => $record->reschedule_reason],
        ]);

        return response()->json(['success' => true, 'message' => 'Inspection rescheduled and inspector notified by email.', 'data' => $record->fresh()->load(['inspector', 'site.customer', 'equipment'])]);
    }

    public function reports(Request $request): JsonResponse
    {
        $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'equipment_id' => ['sometimes', 'integer'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $reports = $this->baseQuery($request)
            ->whereNotNull('report_path')
            ->when($request->filled('equipment_id'), fn (Builder $query) => $query->where('equipment_id', $request->integer('equipment_id')))
            ->when($request->filled('q'), function (Builder $query) use ($request): void {
                $term = $request->string('q')->toString();
                $query->where(fn (Builder $query) => $query->where('report_number', 'like', "%{$term}%")
                    ->orWhereHas('equipment', fn (Builder $equipment) => $equipment->where('name', 'like', "%{$term}%")));
            })
            ->with(['equipment', 'site.customer', 'inspector'])
            ->latest('completed_at')
            ->paginate($request->integer('per_page', 15));

        return response()->json(['success' => true, 'data' => $reports]);
    }

    public function report(Request $request, int $inspection): JsonResponse
    {
        $record = $this->baseQuery($request)
            ->whereNotNull('report_path')
            ->with(['equipment', 'site.customer', 'inspector'])
            ->findOrFail($inspection);

        return response()->json(['success' => true, 'data' => $record]);
    }

    public function updateStatus(Request $request, int $inspection, InspectionQrCodeService $qrCodes): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['in_progress', 'completed'])],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'condition_status' => ['sometimes', Rule::in(['operational', 'maintenance', 'critical'])],
            'observations' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'compliance_status' => ['sometimes', 'nullable', Rule::in(['compliant', 'approved', 'conditional', 'non_compliant'])],
            'inspection_data' => ['sometimes', 'array'],
        ]);
        abort_if($request->attributes->get('account_type') === 'customer', 403, 'Customers cannot update inspection status.');
        $record = Inspection::where('admin_id', $request->attributes->get('admin_id'))
            ->when(
                $request->attributes->get('api_token')?->staff_id,
                fn (Builder $query, int $staffId) => $query->where('inspector_id', $staffId),
            )
            ->findOrFail($inspection);
        if (isset($validated['inspection_data'])) {
            $validated['inspection_data'] = app(AuditTemplateService::class)->validateSubmission(
                $record->audit_type,
                $validated['inspection_data'],
            );
        }
        if ($validated['status'] === 'completed') {
            $validated['condition_status'] ??= 'operational';
            $validated['observations'] ??= $validated['notes'] ?? 'Inspection completed.';
            $validated['compliance_status'] ??= 'approved';
        }
        $record->update($validated + ['completed_at' => $validated['status'] === 'completed' ? now() : null]);

        if ($validated['status'] === 'completed' && ! $record->report_path) {
            $reportNumber = 'AE-RPT-'.now()->format('Y').'-'.str_pad((string) $record->id, 4, '0', STR_PAD_LEFT);
            $report = InspectionReportPdfService::generate($record->fresh(), $reportNumber);
            $qrCode = $qrCodes->generate($record);
            $record->update([
                'report_number' => $reportNumber,
                'report_path' => $report['path'],
                'report_size' => $report['size'],
                'documents' => $report['documents'],
                'qr_token' => $qrCode['token'],
                'qr_code_path' => $qrCode['path'],
            ]);
            $record->equipment?->update(['condition_status' => $validated['condition_status'], 'next_inspection_at' => null]);
        }

        return response()->json(['success' => true, 'message' => 'Inspection status updated.', 'data' => $record->fresh()->load(['inspector', 'site.customer', 'equipment'])]);
    }

    private function baseQuery(Request $request): Builder
    {
        return Inspection::query()->where('admin_id', $request->attributes->get('admin_id'));
    }
}
