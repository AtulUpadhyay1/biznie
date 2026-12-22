<?php

namespace App\Http\Controllers\Api\V2\Webhook;

use App\Http\Controllers\Controller;
use App\Services\Calls\SellerCallService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Sarvam posts here when a seller call is over. Public by nature, so the
 * per-call token sent with the call is what proves the post is genuine.
 */
class SarvamCallController extends Controller
{
    public function __invoke(Request $request, SellerCallService $calls): JsonResponse
    {
        if (! $calls->handleWebhook($request->all())) {
            return response()->json(['success' => false, 'message' => 'Unknown call.'], 403);
        }

        return response()->json(['success' => true]);
    }
}
