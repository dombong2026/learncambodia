<?php

use App\Http\Controllers\Workspace\AdminSocialPublishingController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Workspace\AdminSocialPageOAuthController;

Route::prefix('social-media')->name('social-media.')->controller(AdminSocialPublishingController::class)->group(function (): void {
    Route::post('/oauth/{provider}/start', [AdminSocialPageOAuthController::class,'start'])->whereIn('provider',['facebook','linkedin','linkedin-member'])->middleware('throttle:6,1,social-oauth-start')->name('oauth.start');
    Route::get('/oauth/{provider}/callback', [AdminSocialPageOAuthController::class,'callback'])->whereIn('provider',['facebook','linkedin','linkedin-member'])->middleware('throttle:10,1,social-oauth-callback')->name('oauth.callback');
    Route::post('/facebook/discover', [AdminSocialPageOAuthController::class,'discoverFacebook'])->middleware('throttle:6,1,social-facebook-discover')->name('facebook.discover');
    Route::get('/oauth/choose', [AdminSocialPageOAuthController::class,'choose'])->name('oauth.choose');
    Route::post('/oauth/choose', [AdminSocialPageOAuthController::class,'save'])->middleware('throttle:6,1,social-oauth-save')->name('oauth.save');
    Route::get('/mcp-schedule-approval', [\App\Http\Controllers\Workspace\AdminMcpSocialScheduleApprovalController::class,'show'])->middleware(['password.confirm','throttle:10,1,mcp-social-schedule-page'])->name('mcp-schedule-approval');
    Route::post('/mcp-schedule-approval/review', [\App\Http\Controllers\Workspace\AdminMcpSocialScheduleApprovalController::class,'review'])->middleware(['password.confirm','throttle:10,1,mcp-social-schedule-review'])->name('mcp-schedule-review');
    Route::post('/mcp-schedule-approval/approve', [\App\Http\Controllers\Workspace\AdminMcpSocialScheduleApprovalController::class,'approve'])->middleware(['password.confirm','throttle:6,1,mcp-social-schedule-approve'])->name('mcp-schedule-approve');
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'index')->name('create');
    Route::get('/posts', 'index')->name('posts.index');
    Route::get('/calendar', 'index')->name('calendar');
    Route::get('/destinations', 'index')->name('destinations');
    Route::get('/content-search', [\App\Http\Controllers\Workspace\SocialPublishingContentController::class, '__invoke'])->middleware('throttle:60,1')->name('content.search');
    Route::get('/media-search', 'mediaSearch')->middleware('throttle:60,1')->name('media.search');
    Route::get('/pages/connect', 'connectForm')->middleware('password.confirm')->name('connect');
    Route::post('/pages', 'connect')->middleware('throttle:6,1,social-connect')->name('pages.store');
    Route::delete('/pages/{page}', 'disconnect')->whereNumber('page')->middleware('throttle:10,1')->name('pages.disconnect');
    Route::get('/batches/{batch}/review', 'batchReview')->whereUlid('batch')->middleware('password.confirm')->name('batches.review');
    Route::post('/batches/{batch}/confirm', 'batchConfirm')->whereUlid('batch')->middleware('throttle:6,1,social-batch')->name('batches.confirm');
    Route::post('/posts', 'store')->middleware('throttle:20,1')->name('posts.store');
    Route::get('/posts/{post}/review', 'review')->whereUlid('post')->middleware('password.confirm')->name('posts.review');
    Route::patch('/posts/{post}', 'update')->whereUlid('post')->middleware('throttle:20,1')->name('posts.update');
    Route::get('/posts/{post}/photo/{photo}', 'photo')->whereUlid('post')->whereNumber('photo')->name('posts.photo');
    Route::get('/posts/{post}/video', 'video')->whereUlid('post')->name('posts.video');
    Route::delete('/posts/{post}', 'destroyDraft')->whereUlid('post')->middleware('throttle:10,1,social-delete')->name('posts.destroy');
    Route::post('/posts/{post}/duplicate', 'duplicateDraft')->whereUlid('post')->middleware('throttle:10,1,social-duplicate')->name('posts.duplicate');
    Route::patch('/posts/{post}/schedule', 'reschedule')->whereUlid('post')->middleware('throttle:10,1,social-reschedule')->name('posts.reschedule');
    Route::post('/posts/{post}/check-video', 'checkVideo')->whereUlid('post')->middleware('throttle:6,1,social-video-check')->name('posts.check-video');
    Route::post('/posts/{post}/cancel', 'cancel')->whereUlid('post')->middleware('throttle:20,1,social-cancel')->name('posts.cancel');
    Route::post('/posts/{post}/publish', 'publish')->whereUlid('post')->middleware('throttle:6,1,social-publish')->name('posts.publish');
});
