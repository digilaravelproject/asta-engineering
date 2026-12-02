<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AuditTemplateService;
use Illuminate\Http\JsonResponse;

class AuditTemplateController extends Controller
{
    public function __invoke(AuditTemplateService $templates): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $templates->document()]);
    }
}
