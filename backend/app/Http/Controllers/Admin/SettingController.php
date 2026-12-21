<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateSettingsRequest;
use App\Models\Setting;
use App\Services\SettingService;
use Illuminate\Http\JsonResponse;

/**
 * The platform settings an administrator can read and change.
 *
 * Both actions answer with the whole registry — every key, its current value and
 * the metadata the screen renders — so a Save returns the same shape the screen
 * loaded, and the client never has to reconcile two payloads.
 */
class SettingController extends Controller
{
    public function __construct(private readonly SettingService $settings)
    {
    }

    public function index(): JsonResponse
    {
        $this->authorize('viewAny', Setting::class);

        return response()->json(['data' => $this->settings->all()]);
    }

    public function update(UpdateSettingsRequest $request): JsonResponse
    {
        $this->authorize('update', Setting::class);

        $this->settings->put($request->settings());

        return response()->json(['data' => $this->settings->all()]);
    }
}
