<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'sinora')->name('sinora');
Route::view('/share', 'sinora')->name('sinora.share');
