<?php

use Illuminate\Support\Facades\Route;

Route::get('/login', function () {
    return redirect()->to('/admin/login');
})->name('login');

// The front door: send people to the right place instead of showing a placeholder page.
Route::get('/', function () {
    $adminHost = config('lms.admin_domain');

    if (! $adminHost) {
        return redirect('/admin');
    }

    return request()->getHost() === $adminHost
        ? redirect('/admin/login')
        : redirect()->away(config('lms.student_app_url'));
});
