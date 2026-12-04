<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AdminNotification;
use App\Models\Equipment;
use App\Models\EquipmentCertificate;
use App\Models\Inspection;
use App\Models\Site;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PortalDashboardController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        if ($request->attributes->get('api_token')?->staff_id) {
            return $this->staffDashboard($request);
        }

        return $request->attributes->get('account_type') === 'customer'
            ? $this->customerDashboard($request)
            : (new DashboardController)($request);
    }

    private function staffDashboard(Request $request): JsonResponse
    {
        $inspectorId = $request->user()->id;
        $adminId = $request->attributes->get('admin_id');
        $inspections = Inspection::query()
            ->where('admin_id', $adminId)
            ->where('inspector_id', $inspectorId);
        $activeInspections = (clone $inspections)->whereIn('status', ['pending', 'in_progress']);
        $assignedEquipmentIds = (clone $inspections)->whereNotNull('equipment_id')->select('equipment_id');
        $pendingCount = (clone $inspections)->where('status', 'pending')->count();
        $inProgressCount = (clone $inspections)->where('status', 'in_progress')->count();
        $completedCount = (clone $inspections)->where('status', 'completed')->count();
        $counts = [
            'todays_visits' => (clone $activeInspections)->whereDate('scheduled_at', today())->count(),
            'pending' => $pendingCount,
            'in_progress' => $inProgressCount,
            'completed' => $completedCount,
            'completed_this_month' => (clone $inspections)->where('status', 'completed')->whereBetween('completed_at', [now()->startOfMonth(), now()->endOfMonth()])->count(),
            'upcoming_next_7_days' => (clone $activeInspections)->whereBetween('scheduled_at', [now()->addDay()->startOfDay(), now()->addDays(7)->endOfDay()])->count(),
            'pending_inspections' => $pendingCount,
            'in_progress_inspections' => $inProgressCount,
            'completed_inspections' => $completedCount,
            'assigned_sites' => (clone $inspections)->distinct()->count('site_id'),
            'completed_today' => (clone $inspections)->where('status', 'completed')->whereDate('completed_at', today())->count(),
            'upcoming_renewals' => EquipmentCertificate::whereIn('equipment_id', $assignedEquipmentIds)->whereBetween('expires_at', [today(), today()->addDays(15)])->count(),
            'unread_notifications' => AdminNotification::where('admin_id', $adminId)
                ->where(function (Builder $query) use ($inspectorId): void {
                    $query->where('staff_id', $inspectorId)
                        ->orWhere(fn (Builder $query) => $query->whereNull('staff_id')->whereNull('customer_id'));
                })->whereNull('read_at')->count(),
        ];
        $recentAssignments = (clone $inspections)
            ->with(['site.customer', 'equipment'])
            ->orderByRaw("CASE WHEN status = 'completed' THEN 1 ELSE 0 END")
            ->orderBy('scheduled_at')->limit(10)->get();
        $nextVisit = (clone $activeInspections)
            ->with(['site.customer', 'equipment'])
            ->orderBy('scheduled_at')
            ->limit(10)
            ->get();
        $recentReports = $this->recentReports((clone $inspections));

        return response()->json(['success' => true, 'data' => [
            'role' => $request->attributes->get('account_type'),
            'counts' => $counts,
            'next_visit' => $nextVisit,
            'recent_assignments' => $recentAssignments,
            'recent_reports' => $recentReports,
        ]]);
    }

    private function customerDashboard(Request $request): JsonResponse
    {
        $customerId = $request->user()->id;
        $siteIds = Site::where('customer_id', $customerId)->select('id');
        $equipmentIds = Equipment::whereIn('site_id', $siteIds)->select('id');
        $inspections = Inspection::query()
            ->where('admin_id', $request->attributes->get('admin_id'))
            ->whereHas('site', fn (Builder $site) => $site->where('customer_id', $customerId));
        $upcomingInspections = (clone $inspections)
            ->whereIn('status', ['pending', 'in_progress'])
            ->where('scheduled_at', '>=', today()->startOfDay());
        $counts = [
            'active_sites' => Site::where('customer_id', $customerId)->where('is_active', true)->count(),
            'total_sites' => Site::where('customer_id', $customerId)->count(),
            'total_equipment' => Equipment::whereIn('site_id', clone $siteIds)->count(),
            'operational_equipment' => Equipment::whereIn('site_id', clone $siteIds)->where('condition_status', 'operational')->count(),
            'maintenance_equipment' => Equipment::whereIn('site_id', clone $siteIds)->where('condition_status', 'maintenance')->count(),
            'critical_equipment_alerts' => Equipment::whereIn('site_id', clone $siteIds)->where('condition_status', 'critical')->count(),
            'upcoming_inspections' => (clone $upcomingInspections)->count(),
            'total_certificates' => EquipmentCertificate::whereIn('equipment_id', clone $equipmentIds)->count(),
            'upcoming_renewals' => EquipmentCertificate::whereIn('equipment_id', clone $equipmentIds)->whereBetween('expires_at', [today(), today()->addDays(15)])->count(),
            'unread_notifications' => AdminNotification::where('admin_id', $request->attributes->get('admin_id'))
                ->where(function (Builder $query) use ($customerId): void {
                    $query->where('customer_id', $customerId)
                        ->orWhere(fn (Builder $query) => $query->whereNull('staff_id')->whereNull('customer_id'));
                })->whereNull('read_at')->count(),
        ];

        $upcoming = (clone $upcomingInspections)->with(['site', 'equipment'])->orderBy('scheduled_at')->limit(10)->get();
        $recentReports = $this->recentReports((clone $inspections));

        return response()->json(['success' => true, 'data' => [
            'role' => 'customer',
            'counts' => $counts,
            'upcoming_inspections' => $upcoming,
            'recent_reports' => $recentReports,
        ]]);
    }

    private function recentReports(Builder $inspections)
    {
        return $inspections
            ->where('status', 'completed')
            ->with(['site.customer', 'equipment.certificates'])
            ->latest('completed_at')
            ->limit(5)
            ->get();
    }
}
