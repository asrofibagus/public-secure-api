<?php

use Illuminate\Support\Facades\Route;

Route::get('/login', fn () => view('auth.placeholder', [
    'title' => 'Admin login',
    'message' => 'PHASE 2 route skeleton. Autentikasi admin belum diimplementasikan.',
]))->name('login');

Route::get('/', fn () => view('auth.placeholder', [
    'title' => 'Admin dashboard',
    'message' => 'PHASE 2 route skeleton. Dashboard admin belum diimplementasikan.',
]))->middleware('auth:admin')->name('dashboard');
