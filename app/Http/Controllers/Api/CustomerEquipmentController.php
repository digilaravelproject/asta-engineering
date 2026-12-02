<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Equipment;
use App\Models\EquipmentCertificate;
use App\Models\Inspection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

class CustomerEquipmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'site_id' => ['sometimes', 'integer'],
            'condition_status' => ['sometimes', Rule::in(['operational', 'maintenance', 'critical'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $equipment = $this->equipmentQuery($request)
            ->when($validated['site_id'] ?? null, fn (Builder $query, int $siteId) => $query->where('site_id', $siteId))
            ->when($validated['condition_status'] ?? null, fn (Builder $query, string $status) => $query->where('condition_status', $status))
            ->when($validated['q'] ?? null, function (Builder $query, string $term): void {
                $query->where(fn (Builder $query) => $query
                    ->where('name', 'like', "%{$term}%")
                    ->orWhere('equipment_code', 'like', "%{$term}%")
                    ->orWhere('serial_number', 'like', "%{$term}%")
                    ->orWhere('manufacturer', 'like', "%{$term}%"));
            })
            ->with(['site', 'lastInspection', 'nextInspection'])
            ->withCount([
                'certificates',
                'inspections as audit_reports_count' => fn (Builder $query) => $query->where('status', 'completed')->whereNotNull('report_path'),
            ])
            ->latest()
            ->paginate($request->integer('per_page', 15));
        $equipment->getCollection()->each(fn (Equipment $item) => $item->setAttribute(
            'audit_reports_count',
            $item->audit_reports_count + $item->certificates_count,
        ));

        return response()->json(['success' => true, 'data' => $equipment]);
    }

    public function show(Request $request, int $equipment): JsonResponse
    {
        $record = $this->equipmentQuery($request)
            ->with(['site', 'lastInspection', 'nextInspection'])
            ->withCount([
                'certificates',
                'inspections as audit_reports_count' => fn (Builder $query) => $query->where('status', 'completed')->whereNotNull('report_path'),
            ])
            ->findOrFail($equipment);
        $record->setAttribute('audit_reports_count', $record->audit_reports_count + $record->certificates_count);

        return response()->json(['success' => true, 'data' => $record]);
    }

    public function reports(Request $request, int $equipment): JsonResponse
    {
        $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $record = $this->equipmentQuery($request)->findOrFail($equipment);
        $inspectionReports = $record->inspections()
            ->where('status', 'completed')
            ->whereNotNull('report_path')
            ->with(['equipment', 'inspector', 'site'])
            ->get()
            ->map(fn (Inspection $inspection) => $this->inspectionSummary($inspection));
        $certificates = $record->certificates()
            ->get()
            ->map(fn (EquipmentCertificate $certificate) => $this->certificateSummary($certificate));
        $allReports = $inspectionReports->concat($certificates)
            ->sortByDesc('issued_at')
            ->values();
        $perPage = $request->integer('per_page', 15);
        $page = max(1, $request->integer('page', 1));
        $reports = new LengthAwarePaginator(
            $allReports->forPage($page, $perPage)->values(),
            $allReports->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return response()->json(['success' => true, 'data' => $reports]);
    }

    public function report(Request $request, string $report): JsonResponse
    {
        $customerId = $this->customerId($request);
        if (str_starts_with($report, 'certificate-')) {
            $id = (int) substr($report, strlen('certificate-'));
            $certificate = EquipmentCertificate::query()
                ->whereHas('equipment.site', fn (Builder $site) => $site->where('customer_id', $customerId))
                ->with('equipment.site.customer')
                ->findOrFail($id);

            return response()->json(['success' => true, 'data' => $this->certificateSummary($certificate, true)]);
        }

        $query = Inspection::query()
            ->where('status', 'completed')
            ->whereNotNull('report_path')
            ->whereHas('site', fn (Builder $site) => $site->where('customer_id', $customerId))
            ->with(['equipment', 'site.customer', 'inspector']);
        if (str_starts_with($report, 'inspection-')) {
            $query->whereKey((int) substr($report, strlen('inspection-')));
        } elseif (ctype_digit($report)) {
            $query->whereKey((int) $report);
        } else {
            $query->where('report_number', $report);
        }
        $inspection = $query->firstOrFail();

        return response()->json(['success' => true, 'data' => $this->inspectionSummary($inspection, true)]);
    }

    private function equipmentQuery(Request $request): Builder
    {
        $customerId = $this->customerId($request);

        return Equipment::query()->whereHas('site', fn (Builder $site) => $site->where('customer_id', $customerId));
    }

    private function customerId(Request $request): int
    {
        $customerId = $request->attributes->get('api_token')?->customer_id;
        abort_unless($customerId, 403, 'This endpoint is available only to customer accounts.');

        return (int) $customerId;
    }

    private function inspectionSummary(Inspection $inspection, bool $details = false): array
    {
        $summary = [
            'report_id' => 'inspection-'.$inspection->id,
            'source_id' => $inspection->id,
            'report_type' => 'inspection_report',
            'report_number' => $inspection->report_number,
            'title' => ($inspection->equipment?->name ?: 'Equipment').' Inspection Report',
            'issued_at' => $inspection->completed_at?->toIso8601String(),
            'file_size' => $inspection->report_size,
            'file_url' => $inspection->report_url,
            'qr_code_link' => $inspection->qr_code_link,
            'qr_verification_link' => $inspection->qr_verification_link,
        ];

        return $details ? $summary + ['inspection' => $inspection] : $summary;
    }

    private function certificateSummary(EquipmentCertificate $certificate, bool $details = false): array
    {
        $summary = [
            'report_id' => 'certificate-'.$certificate->id,
            'source_id' => $certificate->id,
            'report_type' => 'equipment_certificate',
            'report_number' => $certificate->certificate_number,
            'title' => $certificate->title,
            'issued_at' => $certificate->issued_at?->toDateString(),
            'file_size' => null,
            'file_url' => $certificate->file_url,
            'qr_code_link' => null,
            'qr_verification_link' => null,
        ];

        return $details ? $summary + ['certificate' => $certificate] : $summary;
    }
}
