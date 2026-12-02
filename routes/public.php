<?php

declare(strict_types=1);

/* /api/v1/public — catalogs and coarse platform info (blueprint §14.1). */

use App\Http\Controllers\Api\V1\Public\CatalogController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:public')->group(function (): void {
    Route::get('catalog/categories', [CatalogController::class, 'categories'])->name('catalog.categories');
    Route::get('catalog/interests', [CatalogController::class, 'interests'])->name('catalog.interests');
    Route::get('catalog/locations', [CatalogController::class, 'locations'])->name('catalog.locations');
    Route::get('platform', [CatalogController::class, 'platform'])->name('platform');
});
