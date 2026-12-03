<?php

use App\Http\Controllers\Workspace\AdminSocialPublishingController;
use Illuminate\Support\Facades\Route;

Route::prefix('social-media')->name('social-media.')->controller(AdminSocialPublishingController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::get('/pages/connect', 'connectForm')->middleware('password.confirm')->name('connect');
    Route::post('/pages', 'connect')->middleware('throttle:6,1')->name('pages.store');
    Route::delete('/pages/{page}', 'disconnect')->whereNumber('page')->middleware('throttle:10,1')->name('pages.disconnect');
    Route::post('/posts', 'store')->middleware('throttle:20,1')->name('posts.store');
    Route::get('/posts/{post}/review', 'review')->whereUlid('post')->middleware('password.confirm')->name('posts.review');
    Route::patch('/posts/{post}', 'update')->whereUlid('post')->middleware('throttle:20,1')->name('posts.update');
    Route::post('/posts/{post}/publish', 'publish')->whereUlid('post')->middleware('throttle:6,1')->name('posts.publish');
});
