<?php

use App\Http\Controllers\Api\V1\ImportController;
use App\Http\Controllers\Api\V1\UploadController;
use Illuminate\Support\Facades\Route;

Route::get('/v1/health', fn () => response()->json(['status' => 'ok']));

Route::middleware('media.auth')->prefix('v1')->group(function (): void {
    Route::post('/uploads', UploadController::class);
    Route::post('/imports', ImportController::class);
});
