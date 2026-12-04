<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AdminNotification;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\EquipmentCertificate;
use App\Models\Inspection;
use App\Models\Site;
use App\Models\Staff;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $adminId = $request->attributes->get('admin_id');
        $customerIds = Customer::where('admin_id', $adminId)->select('id');
        $siteIds = Site::whereIn('customer_id', $customerIds)->select('id');
        $equipmentIds = Equipment::whereIn('site_id', $siteIds)->select('id');
        $dueDate = now()->addDays(15)->toDateString();
        $inspections = Inspection::where('admin_id', $adminId);
        $completedInspections = (clone $inspections)->where('status', 'completed');
        $completedCount = (clone $completedInspections)->count();
        $onTimeCompletedCount = (clone $completedInspections)->whereColumn('completed_at', '<=', 'scheduled_at')->count();
        $pendingCount = (clone $inspections)->where('status', 'pending')->count();
        $inProgressCount = (clone $inspections)->where('status', 'in_progress')->count();

        $counts = [
            'total_customers' => Customer::where('admin_id', $adminId)->count(),
            'new_customers_this_month' => Customer::where('admin_id', $adminId)->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])->count(),
            'active_sites' => Site::whereIn('customer_id', clone $customerIds)->where('is_active', true)->count(),
            'total_sites' => Site::whereIn('customer_id', clone $customerIds)->count(),
            'total_equipment' => Equipment::whereIn('site_id', clone $siteIds)->count(),
            'equipment_audited' => (clone $completedInspections)
                ->whereNotNull('equipment_id')->distinct()->count('equipment_id'),
            'total_certificates' => EquipmentCertificate::whereIn('equipment_id', clone $equipmentIds)->count(),
            'field_engineers' => Staff::where('admin_id', $adminId)->where('role', 'inspector')->where('is_active', true)->count(),
            'officers' => Staff::where('admin_id', $adminId)->where('role', 'inspector')->count(),
            'active_officers_today' => (clone $inspections)->whereIn('status', ['pending', 'in_progress'])->whereDate('scheduled_at', today())->distinct()->count('inspector_id'),
            'renewals_pending' => EquipmentCertificate::whereIn('equipment_id', clone $equipmentIds)->whereDate('expires_at', '>=', now()->toDateString())->whereDate('expires_at', '<=', $dueDate)->count(),
            'renewals_due' => EquipmentCertificate::whereIn('equipment_id', clone $equipmentIds)->whereDate('expires_at', '>=', now()->toDateString())->whereDate('expires_at', '<=', $dueDate)->count(),
            'pending' => $pendingCount,
            'in_progress' => $inProgressCount,
            'pending_inspections' => $pendingCount,
            'in_progress_inspections' => $inProgressCount,
            'completed_inspections' => $completedCount,
            'overdue_inspections' => (clone $inspections)->whereIn('status', ['pending', 'in_progress'])->where('scheduled_at', '<', now())->count(),
            'on_time_completion_rate' => $completedCount === 0 ? 0 : round(($onTimeCompletedCount / $completedCount) * 100, 2),
            'critical_equipment_alerts' => Equipment::whereIn('site_id', clone $siteIds)->where('condition_status', 'critical')->count(),
            'total_users' => Staff::where('admin_id', $adminId)->count(),
            'inspections' => (clone $inspections)->count(),
            'unread_notifications' => AdminNotification::where('admin_id', $adminId)->whereNull('staff_id')->whereNull('customer_id')->whereNull('read_at')->count(),
        ];

        $recentFeed = AdminNotification::where('admin_id', $adminId)->whereNull('staff_id')->whereNull('customer_id')->latest()->limit(10)->get();

        return response()->json(['success' => true, 'data' => [
            'role' => 'admin',
            'counts' => $counts,
            'inspection_status' => [
                'total' => $counts['inspections'],
                'completed' => $counts['completed_inspections'],
                'pending' => $pendingCount,
                'in_progress' => $inProgressCount,
                'overdue' => $counts['overdue_inspections'],
            ],
            'recent_feed' => $recentFeed,
            'recent_activity' => $recentFeed,
        ]]);
    }
}
