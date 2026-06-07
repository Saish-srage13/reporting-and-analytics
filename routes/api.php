<?php

use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return response()->json(['status' => 'ok']);
});

Route::middleware(['client', 'resolve.company'])->group(function () {
    // Company-scoped API endpoints go here
});
