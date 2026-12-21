<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AiMonitorService;
use Illuminate\Http\JsonResponse;

/**
 * What the AI has cost and whether its work is succeeding.
 *
 * A single read-only endpoint: the aggregate is small and fixed-shape, so there
 * is nothing to paginate and nothing to write. Gated by the admin-only
 * `view-ai-monitor` gate.
 */
class AiMonitorController extends Controller
{
    public function __construct(private readonly AiMonitorService $monitor)
    {
    }

    public function index(): JsonResponse
    {
        $this->authorize('view-ai-monitor');

        return response()->json(['data' => $this->monitor->overview()]);
    }
}
