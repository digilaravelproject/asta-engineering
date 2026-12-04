<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StaticPage;
use Illuminate\Http\JsonResponse;

class StaticPageController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => StaticPage::where('is_active', true)->orderBy('id')->get(),
        ]);
    }

    public function show(string $slug): JsonResponse
    {
        $page = StaticPage::where('is_active', true)->where('slug', $slug)->firstOrFail();

        return response()->json(['success' => true, 'data' => $page]);
    }
}
