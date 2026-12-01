<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Inspection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MobileInspectionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $this->validateFilters($request);
        $query = $this->accessibleInspections($request)->whereIn('status', ['pending', 'in_progress']);
        $this->applyFilters($query, $validated);

        return response()->json([
            'success' => true,
            'data' => $query->with(['site.customer', 'site.state', 'equipment'])
                ->orderBy('scheduled_at')->paginate($request->integer('per_page', 15)),
        ]);
    }

    public function show(Request $request, int $inspection): JsonResponse
    {
        $record = $this->accessibleInspections($request)
            ->with(['inspector', 'site.customer', 'site.state', 'equipment.certificates'])
            ->findOrFail($inspection);

        return response()->json(['success' => true, 'data' => $record]);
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
            'status' => $history ? ['prohibited'] : ['sometimes', Rule::in(['pending', 'in_progress'])],
            'date_from' => ['sometimes', 'date'],
            'date_to' => ['sometimes', 'date', 'after_or_equal:date_from'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
    }

    private function applyFilters(Builder $query, array $filters, string $dateColumn = 'scheduled_at'): void
    {
        $query->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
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
}
