<?php

use App\Http\Controllers\IssueController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'issue')->name('issue.form');
Route::post('/issues', [IssueController::class, 'store'])->name('issue.store');
