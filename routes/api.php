<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\OpmlController;
use App\Http\Controllers\SinoraApiController;
use App\Http\Controllers\SyncController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('/me', [AuthController::class, 'user']);
    Route::delete('/logout', [AuthController::class, 'logout']);
    Route::get('/feeds', [SinoraApiController::class, 'feeds']);
    Route::get('/navigation', [SinoraApiController::class, 'navigation']);
    Route::post('/feeds', [SinoraApiController::class, 'addFeed']);
    Route::get('/opml/export', [OpmlController::class, 'export']);
    Route::post('/feeds/{feed}/refresh', [SinoraApiController::class, 'refreshFeed']);
    Route::delete('/feeds/{feed}', [SinoraApiController::class, 'unsubscribeFeed']);
    Route::get('/feeds/{feed}/refresh-history', [SinoraApiController::class, 'feedRefreshHistory']);
    Route::post('/feeds/{feed}/download', [SinoraApiController::class, 'downloadFeed']);
    Route::post('/tags/{tag}/download', [SinoraApiController::class, 'downloadTag']);
    Route::patch('/tags/{tag}', [SinoraApiController::class, 'renameTag']);
    Route::delete('/tags/{tag}', [SinoraApiController::class, 'deleteTag']);
    Route::get('/articles', [SinoraApiController::class, 'articles']);
    Route::get('/article-counts', [SinoraApiController::class, 'articleCounts']);
    Route::post('/articles/mark-all-read', [SinoraApiController::class, 'markAllRead']);
    Route::post('/articles/bulk-action', [SinoraApiController::class, 'bulkAction']);
    Route::get('/articles/{article}', [SinoraApiController::class, 'article']);
    Route::post('/articles/{article}/extract', [SinoraApiController::class, 'extract']);
    Route::post('/refresh', [SinoraApiController::class, 'refresh']);
    Route::post('/captures', [SinoraApiController::class, 'capture']);
    Route::get('/downloads', [SinoraApiController::class, 'downloads']);
    Route::patch('/articles/{article}/state', [SinoraApiController::class, 'state']);
    Route::post('/articles/{article}/download', [SinoraApiController::class, 'download']);
    Route::delete('/articles/{article}/download', [SinoraApiController::class, 'removeDownload']);
    Route::post('/sync/push', [SyncController::class, 'push']);
    Route::get('/sync/pull', [SyncController::class, 'pull']);
});
