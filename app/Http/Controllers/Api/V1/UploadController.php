<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Media\MediaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

class UploadController extends Controller
{
    public function __construct(private readonly MediaService $media)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $maxKb = (int) ceil(((int) config('media.max_upload_bytes', 10485760)) / 1024);

        $validated = $request->validate([
            'file' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:'.$maxKb],
            'purpose' => ['required', 'string', Rule::in((array) config('media.allowed_purposes', []))],
            'owner_ref' => ['required', 'string', 'max:255'],
            'idempotency_key' => ['nullable', 'string', 'max:255'],
        ]);

        $env = (string) $request->attributes->get('media_env', '');
        if ($env === '') {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $file = $request->file('file');
        if (! $file) {
            return response()->json(['message' => 'File is required.'], 422);
        }

        $bytes = @file_get_contents($file->getRealPath());
        if ($bytes === false || $bytes === '') {
            return response()->json(['message' => 'Unable to read uploaded file.'], 422);
        }

        try {
            $data = $this->media->storeUpload(
                env: $env,
                purpose: (string) $validated['purpose'],
                ownerRef: (string) $validated['owner_ref'],
                bytes: $bytes,
                idempotencyKey: isset($validated['idempotency_key']) ? (string) $validated['idempotency_key'] : null,
                sourceUrl: null,
            );
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Unable to process image.',
            ], 422);
        }

        return response()->json([
            'data' => $data,
        ], 200);
    }
}
