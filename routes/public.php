<?php

declare(strict_types=1);

/* /api/v1/public — catalogs and coarse platform info (blueprint §14.1). */

use App\Http\Controllers\Api\V1\Public\CatalogController;
use App\Http\Controllers\Api\V1\Public\CmsPublicController;
use App\Http\Controllers\Api\V1\Ride\TripShareController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:public')->group(function (): void {
    Route::get('catalog/categories', [CatalogController::class, 'categories'])->name('catalog.categories');
    Route::get('catalog/interests', [CatalogController::class, 'interests'])->name('catalog.interests');
    Route::get('catalog/locations', [CatalogController::class, 'locations'])->name('catalog.locations');
    Route::get('platform', [CatalogController::class, 'platform'])->name('platform');
    Route::get('site-settings', [CatalogController::class, 'siteSettings'])->name('site-settings');
});

/* Website CMS content (owner decision 2026-12-03). */
// "Share my trip" links (token in the path; unknown/expired → 404).
Route::get('trips/{token}', [TripShareController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:public')->name('trips.show');

Route::middleware('throttle:public')->prefix('cms')->name('cms.')->group(function (): void {
    $slug = '[a-z0-9]+(?:-[a-z0-9]+)*';
    Route::get('home', [CmsPublicController::class, 'home'])->name('home');
    Route::get('pages/{slug}', [CmsPublicController::class, 'page'])->where('slug', $slug)->name('page');
    Route::get('posts/{type}', [CmsPublicController::class, 'posts'])->whereIn('type', ['blog', 'news'])->name('posts');
    Route::get('posts/{type}/{slug}', [CmsPublicController::class, 'post'])->whereIn('type', ['blog', 'news'])->where('slug', $slug)->name('post');
    Route::get('blog-categories', [CmsPublicController::class, 'blogCategories'])->name('blog-categories');
    Route::get('faqs', [CmsPublicController::class, 'faqs'])->name('faqs');
    Route::get('gallery', [CmsPublicController::class, 'gallery'])->name('gallery');
    Route::get('notices', [CmsPublicController::class, 'notices'])->name('notices');
    Route::get('notices/{slug}', [CmsPublicController::class, 'notice'])->where('slug', $slug)->name('notice');
    Route::get('popups', [CmsPublicController::class, 'popups'])->name('popups');
});
Route::post('cms/enquiries', [CmsPublicController::class, 'enquire'])->middleware('throttle:enquiries')->name('cms.enquiries.store');
