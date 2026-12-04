<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Inspection;
use App\Services\AuditTemplateService;
use App\Services\InspectionQrCodeService;
use App\Services\InspectionReportPdfService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MobileInspectionController extends Controller
{
    public function todayCount(Request $request): JsonResponse
    {
        $count = $this->accessibleInspections($request)
            ->whereIn('status', ['pending', 'in_progress'])
            ->whereDate('scheduled_at', today())
            ->count();

        return response()->json(['success' => true, 'data' => [
            'date' => today()->toDateString(),
            'todays_visit_count' => $count,
        ]]);
    }

    public function index(Request $request): JsonResponse
    {
        $validated = $this->validateFilters($request);
        $query = $this->accessibleInspections($request)->whereIn('status', ['pending', 'in_progress', 'completed']);
        $this->applyFilters($query, $validated);

        $inspections = $query->with(['site.customer', 'site.state', 'site.equipments.certificates', 'equipment.certificates'])
            ->orderBy('scheduled_at')->paginate($request->integer('per_page', 15));
        $inspections->getCollection()->each(fn (Inspection $inspection) => $this->resolveSiteEquipment($inspection));

        return response()->json([
            'success' => true,
            'data' => $inspections,
        ]);
    }

    public function show(Request $request, int $inspection): JsonResponse
    {
        $record = $this->accessibleInspections($request)
            ->with(['inspector', 'site.customer', 'site.state', 'site.equipments.certificates', 'equipment.certificates'])
            ->findOrFail($inspection);
        $this->resolveSiteEquipment($record);

        return response()->json(['success' => true, 'data' => $record]);
    }

    public function start(Request $request, int $inspection, AuditTemplateService $templates): JsonResponse
    {
        $request->validate(['inspection_data' => ['sometimes', 'array']]);
        abort_if($request->attributes->get('account_type') === 'customer', 403, 'Customers cannot start inspections.');
        $record = $this->accessibleInspections($request)
            ->with(['inspector', 'site.customer', 'site.state', 'site.equipments.certificates', 'equipment.certificates'])
            ->findOrFail($inspection);
        $this->resolveSiteEquipment($record);
        $template = $templates->findOrFail($record->audit_type);
        $data = $request->input('inspection_data', $record->inspection_data ?? []);
        if ($request->has('inspection_data')) {
            $data = $templates->validateSubmission($record->audit_type, $data);
        }
        $record->update([
            'status' => 'in_progress',
            'started_at' => $record->status === 'completed' ? now() : ($record->started_at ?? now()),
            'completed_at' => null,
            'inspection_data' => $data,
        ]);

        return response()->json(['success' => true, 'message' => 'Inspection started.', 'data' => [
            'inspection' => tap($record->fresh()->load(['inspector', 'site.customer', 'site.state', 'site.equipments.certificates', 'equipment.certificates']), fn (Inspection $inspection) => $this->resolveSiteEquipment($inspection)),
            'template' => $template,
        ]]);
    }

    public function complete(Request $request, int $inspection, AuditTemplateService $templates, InspectionQrCodeService $qrCodes): JsonResponse
    {
        $validated = $request->validate([
            'inspection_data' => ['required', 'array'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'observations' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'condition_status' => ['sometimes', Rule::in(['operational', 'maintenance', 'critical'])],
            'compliance_status' => ['sometimes', Rule::in(['compliant', 'approved', 'conditional', 'non_compliant'])],
        ]);
        abort_if($request->attributes->get('account_type') === 'customer', 403, 'Customers cannot complete inspections.');
        $record = $this->accessibleInspections($request)->whereIn('status', ['pending', 'in_progress'])
            ->with(['site.equipments.certificates', 'equipment.certificates'])
            ->findOrFail($inspection);
        $this->resolveSiteEquipment($record);
        $submission = $templates->validateSubmission($record->audit_type, $validated['inspection_data']);
        $result = $submission['result'] ?? null;
        $condition = $validated['condition_status'] ?? match ($result) {
            'UNFIT_FOR_USE' => 'critical',
            'NEED_REPAIRS' => 'maintenance',
            default => 'operational',
        };
        $compliance = $validated['compliance_status'] ?? match ($result) {
            'UNFIT_FOR_USE' => 'non_compliant',
            'NEED_REPAIRS' => 'conditional',
            default => 'approved',
        };
        $record->fill([
            'status' => 'completed',
            'started_at' => $record->started_at ?? now(),
            'completed_at' => now(),
            'inspection_data' => $submission,
            'notes' => $validated['notes'] ?? $record->notes,
            'observations' => $validated['observations'] ?? ($submission['additional_info']['3.30'] ?? $submission['additional_info']['3.37'] ?? 'Inspection completed.'),
            'condition_status' => $condition,
            'compliance_status' => $compliance,
        ]);

        $reportNumber = 'AE-RPT-'.now()->format('Y').'-'.str_pad((string) $record->id, 4, '0', STR_PAD_LEFT);
        $report = InspectionReportPdfService::generate($record, $reportNumber);
        $qrCode = $qrCodes->generate($record);
        $record->fill([
            'report_number' => $reportNumber,
            'report_path' => $report['path'],
            'report_size' => $report['size'],
            'documents' => $report['documents'],
            'qr_token' => $qrCode['token'],
            'qr_code_path' => $qrCode['path'],
        ])->save();
        $record->equipment?->update(['condition_status' => $condition, 'next_inspection_at' => null]);

        $completed = $record->fresh()->load(['inspector', 'site.customer', 'site.equipments.certificates', 'equipment.certificates']);
        $this->resolveSiteEquipment($completed);

        return response()->json(['success' => true, 'message' => 'Inspection completed and documents generated.', 'data' => $completed]);
    }

    public function history(Request $request): JsonResponse
    {
        $validated = $this->validateFilters($request, true);
        $query = $this->accessibleInspections($request)->where('status', 'completed');
        $this->applyFilters($query, $validated, 'completed_at');

        return response()->json([
            'success' => true,
            'data' => $query->with(['site.customer', 'equipment.certificates'])
                ->latest('completed_at')->paginate($request->integer('per_page', 15)),
        ]);
    }

    private function accessibleInspections(Request $request): Builder
    {
        $token = $request->attributes->get('api_token');
        $query = Inspection::query()->where('admin_id', $request->attributes->get('admin_id'));

        if ($token?->staff_id) {
            return $query->where('inspector_id', $token->staff_id);
        }

        if ($token?->customer_id) {
            return $query->whereHas('site', fn (Builder $site) => $site->where('customer_id', $token->customer_id));
        }

        return $query;
    }

    private function validateFilters(Request $request, bool $history = false): array
    {
        return $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'equipment_id' => ['sometimes', 'integer', 'exists:equipments,id'],
            'status' => $history ? ['prohibited'] : ['sometimes', Rule::in(['pending', 'in_progress', 'completed'])],
            'today' => ['sometimes', 'boolean'],
            'date_from' => ['sometimes', 'date'],
            'date_to' => ['sometimes', 'date', 'after_or_equal:date_from'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
    }

    private function applyFilters(Builder $query, array $filters, string $dateColumn = 'scheduled_at'): void
    {
        $query->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['equipment_id'] ?? null, fn (Builder $query, int $equipmentId) => $query->where('equipment_id', $equipmentId))
            ->when($filters['today'] ?? false, fn (Builder $query) => $query->whereDate($dateColumn, today()))
            ->when($filters['date_from'] ?? null, fn (Builder $query, string $date) => $query->whereDate($dateColumn, '>=', $date))
            ->when($filters['date_to'] ?? null, fn (Builder $query, string $date) => $query->whereDate($dateColumn, '<=', $date))
            ->when($filters['q'] ?? null, function (Builder $query, string $term): void {
                $query->where(function (Builder $query) use ($term): void {
                    $query->whereHas('site', fn (Builder $site) => $site->where('site_name', 'like', "%{$term}%")
                        ->orWhereHas('customer', fn (Builder $customer) => $customer->where('company_name', 'like', "%{$term}%")))
                        ->orWhereHas('equipment', fn (Builder $equipment) => $equipment->where('name', 'like', "%{$term}%")
                            ->orWhere('equipment_code', 'like', "%{$term}%"));
                });
            });
    }

    private function resolveSiteEquipment(Inspection $inspection): void
    {
        if ($inspection->equipment !== null || ! $inspection->relationLoaded('site')) {
            return;
        }

        $siteEquipment = $inspection->site?->equipments;
        if ($siteEquipment?->count() === 1) {
            $inspection->setRelation('equipment', $siteEquipment->first());
        }
    }
}
