<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\FactureResource;
use App\Http\Resources\PaiementResource;
use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(private readonly DashboardService $dashboardService) {}

    public function stats(Request $request): JsonResponse
    {
        $stats = $this->dashboardService->pour($request->user());

        $stats['recent_factures'] = FactureResource::collection($stats['recent_factures']);
        $stats['recent_paiements'] = PaiementResource::collection($stats['recent_paiements']);

        return response()->json(['data' => $stats]);
    }
}
