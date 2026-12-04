<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Inspection;
use App\Services\AuditTemplateService;
use Illuminate\Http\Request;

class InspectionVerificationController extends Controller
{
    public function __invoke(Request $request, string $token, AuditTemplateService $templates)
    {
        $inspection = Inspection::query()
            ->where('qr_token', $token)
            ->with(['equipment', 'site.customer', 'site.state', 'inspector'])
            ->firstOrFail();

        $history = $inspection->equipment_id
            ? Inspection::query()
                ->where('equipment_id', $inspection->equipment_id)
                ->where('admin_id', $inspection->admin_id)
                ->with(['equipment', 'site.customer', 'site.state', 'inspector'])
                ->orderByDesc('scheduled_at')
                ->get()
            : collect([$inspection]);

        $data = [
            'verified' => true,
            'current_inspection' => $inspection,
            'inspection_history' => $history,
            'history_count' => $history->count(),
        ];

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'data' => $data]);
        }

        if ($inspection->report_url) {
            return redirect()->to($inspection->report_url);
        }

        $template = $inspection->audit_type ? $templates->find($inspection->audit_type) : null;

        return response()->view('inspection-verification', ['data' => $data, 'template' => $template]);
    }
}
