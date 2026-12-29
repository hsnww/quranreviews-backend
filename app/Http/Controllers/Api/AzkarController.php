<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Zikr;
use Illuminate\Http\JsonResponse;

/** أذكار المسلم لتطبيق الجوال: عامة للقراءة، وتُحرَّر من لوحة الإدارة. */
class AzkarController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => Zikr::active()
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(['id', 'category', 'text', 'count', 'note', 'virtue', 'source', 'prayers']),
        ]);
    }
}
