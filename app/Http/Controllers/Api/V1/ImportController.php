<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Media\MediaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

class ImportController extends Controller
{
    public function __construct(private readonly MediaService $media)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'source_url' => ['required', 'string', 'max:2048'],
            'purpose' => ['required', 'string', Rule::in((array) config('media.allowed_purposes', []))],
            'owner_ref' => ['required', 'string', 'max:255', 'regex:/\\S/'],
            'idempotency_key' => ['nullable', 'string', 'max:255'],
        ]);

        $env = (string) $request->attributes->get('media_env', '');
        if ($env === '') {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        try {
            $result = $this->media->importFromUrl(
                env: $env,
                purpose: (string) $validated['purpose'],
                ownerRef: (string) $validated['owner_ref'],
                sourceUrl: (string) $validated['source_url'],
                idempotencyKey: isset($validated['idempotency_key']) ? (string) $validated['idempotency_key'] : null,
            );
        } catch (Throwable $e) {
            // Absolute fail-safe: never throw uncaught for import.
            report($e);

            return response()->json([
                'data' => null,
                'reason' => 'unexpected_error',
            ], 200);
        }

        if (($result['data'] ?? null) === null) {
            return response()->json([
                'data' => null,
                'reason' => $result['reason'] ?? 'import_failed',
            ], 200);
        }

        return response()->json([
            'data' => $result['data'],
        ], 200);
    }
}
