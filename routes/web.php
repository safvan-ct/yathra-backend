<?php

use Illuminate\Support\Facades\Route;

Route::redirect('/', '/backend/login');

require __DIR__ . '/backend.php';
