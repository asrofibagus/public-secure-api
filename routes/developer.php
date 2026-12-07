<?php

use Illuminate\Support\Facades\Route;

Route::get('/login', fn () => view('auth.placeholder', [
    'title' => 'Developer login',
    'message' => 'PHASE 2 route skeleton. Autentikasi developer belum diimplementasikan.',
]))->name('login');

Route::get('/', fn () => view('auth.placeholder', [
    'title' => 'Developer portal',
    'message' => 'PHASE 2 route skeleton. Portal developer belum diimplementasikan.',
]))->middleware('auth:developer')->name('dashboard');
