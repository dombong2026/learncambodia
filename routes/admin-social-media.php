<?php

use App\Http\Controllers\Workspace\AdminSocialPublishingController;
use Illuminate\Support\Facades\Route;

Route::prefix('social-media')->name('social-media.')->controller(AdminSocialPublishingController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::get('/pages/connect', 'connectForm')->middleware('password.confirm')->name('connect');
    Route::post('/pages', 'connect')->middleware('throttle:6,1,social-connect')->name('pages.store');
    Route::delete('/pages/{page}', 'disconnect')->whereNumber('page')->middleware('throttle:10,1')->name('pages.disconnect');
    Route::post('/posts', 'store')->middleware('throttle:20,1')->name('posts.store');
    Route::get('/posts/{post}/review', 'review')->whereUlid('post')->middleware('password.confirm')->name('posts.review');
    Route::patch('/posts/{post}', 'update')->whereUlid('post')->middleware('throttle:20,1')->name('posts.update');
    Route::get('/posts/{post}/photo/{photo}', 'photo')->whereUlid('post')->whereNumber('photo')->name('posts.photo');
    Route::post('/posts/{post}/cancel', 'cancel')->whereUlid('post')->middleware('throttle:20,1,social-cancel')->name('posts.cancel');
    Route::post('/posts/{post}/publish', 'publish')->whereUlid('post')->middleware('throttle:6,1,social-publish')->name('posts.publish');
});
