<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Support;
use Illuminate\Http\JsonResponse;

class SupportController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $support = Support::query()->where('is_active', true)->latest()->firstOrFail();

        return response()->json(['success' => true, 'data' => $support]);
    }
}
