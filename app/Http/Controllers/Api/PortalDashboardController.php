<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AdminNotification;
use App\Models\Equipment;
use App\Models\EquipmentCertificate;
use App\Models\Inspection;
use App\Models\Site;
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
        $assignedSiteIds = Inspection::where('inspector_id', $inspectorId)->select('site_id');
        $equipmentIds = Equipment::whereIn('site_id', $assignedSiteIds)->select('id');
        $activeInspections = Inspection::where('inspector_id', $inspectorId)->whereIn('status', ['pending', 'in_progress']);
        $counts = [
            'todays_visits' => (clone $activeInspections)->whereDate('scheduled_at', today())->count(),
            'pending' => (clone $activeInspections)->count(),
            'completed_this_month' => Inspection::where('inspector_id', $inspectorId)->where('status', 'completed')->whereBetween('completed_at', [now()->startOfMonth(), now()->endOfMonth()])->count(),
            'upcoming_next_7_days' => (clone $activeInspections)->whereBetween('scheduled_at', [now()->addDay()->startOfDay(), now()->addDays(7)->endOfDay()])->count(),
            'pending_inspections' => (clone $activeInspections)->count(),
            'assigned_sites' => Inspection::where('inspector_id', $inspectorId)->distinct()->count('site_id'),
            'completed_today' => Inspection::where('inspector_id', $inspectorId)->where('status', 'completed')->whereDate('completed_at', today())->count(),
            'upcoming_renewals' => EquipmentCertificate::whereIn('equipment_id', $equipmentIds)->whereBetween('expires_at', [today(), today()->addDays(15)])->count(),
            'unread_notifications' => AdminNotification::where('staff_id', $inspectorId)->whereNull('read_at')->count(),
        ];
        $recentAssignments = Inspection::where('inspector_id', $inspectorId)
            ->with(['site.customer', 'equipment'])
            ->orderByRaw("CASE WHEN status = 'completed' THEN 1 ELSE 0 END")
            ->orderBy('scheduled_at')->limit(10)->get();
        $nextVisit = (clone $activeInspections)->where('scheduled_at', '>=', now())->orderBy('scheduled_at')->with(['site.customer', 'equipment'])->first();
        $recentReports = EquipmentCertificate::whereIn('equipment_id', $equipmentIds)
            ->with('equipment.site')->latest('issued_at')->limit(10)->get();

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
        $upcomingInspections = Inspection::whereIn('site_id', clone $siteIds)
            ->whereIn('status', ['pending', 'in_progress'])->where('scheduled_at', '>=', now());
        $counts = [
            'active_sites' => Site::where('customer_id', $customerId)->where('is_active', true)->count(),
            'total_sites' => Site::where('customer_id', $customerId)->count(),
            'total_equipment' => Equipment::whereIn('site_id', clone $siteIds)->count(),
            'operational_equipment' => Equipment::whereIn('site_id', clone $siteIds)->where('is_active', true)->count(),
            'maintenance_equipment' => Equipment::whereIn('site_id', clone $siteIds)->where('is_active', false)->count(),
            'critical_equipment_alerts' => EquipmentCertificate::whereIn('equipment_id', clone $equipmentIds)->whereDate('expires_at', '<', today())->distinct('equipment_id')->count('equipment_id'),
            'upcoming_inspections' => (clone $upcomingInspections)->count(),
            'total_certificates' => EquipmentCertificate::whereIn('equipment_id', clone $equipmentIds)->count(),
            'upcoming_renewals' => EquipmentCertificate::whereIn('equipment_id', clone $equipmentIds)->whereBetween('expires_at', [today(), today()->addDays(15)])->count(),
            'unread_notifications' => AdminNotification::where('customer_id', $customerId)->whereNull('read_at')->count(),
        ];

        $upcoming = (clone $upcomingInspections)->with(['site', 'equipment'])->orderBy('scheduled_at')->limit(10)->get();
        $recentReports = EquipmentCertificate::whereIn('equipment_id', clone $equipmentIds)
            ->with('equipment.site')->latest('issued_at')->limit(10)->get();

        return response()->json(['success' => true, 'data' => [
            'role' => 'customer',
            'counts' => $counts,
            'upcoming_inspections' => $upcoming,
            'recent_reports' => $recentReports,
        ]]);
    }
}
