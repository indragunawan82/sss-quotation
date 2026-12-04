<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\GoogleController;
use App\Http\Controllers\PartRequestController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');
Route::get('/permintaan/baru', [PartRequestController::class, 'create'])->name('requests.create');
Route::post('/permintaan', [PartRequestController::class, 'store'])->middleware('throttle:10,1')->name('requests.store');
Route::get('/permintaan/berhasil/{uuid}', [PartRequestController::class, 'success'])->name('requests.success');
Route::middleware('guest')->group(function () {
    Route::view('/login', 'auth.login')->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
});
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/admin', [AdminController::class, 'index'])->name('admin.index');
    Route::get('/admin/permintaan/{entry}', [AdminController::class, 'show'])->name('admin.show');
    Route::get('/admin/permintaan/{entry}/koreksi', [AdminController::class, 'edit'])->name('admin.edit');
    Route::put('/admin/permintaan/{entry}', [AdminController::class, 'update'])->name('admin.update');
    Route::patch('/admin/permintaan/{entry}/status', [AdminController::class, 'status'])->name('admin.status');
    Route::put('/admin/permintaan/{entry}/pengadaan', [\App\Http\Controllers\ProcurementController::class, 'save'])->name('admin.procurement.save');
    Route::post('/admin/permintaan/{entry}/pengadaan/excel', [\App\Http\Controllers\ProcurementController::class, 'workbook'])->name('admin.procurement.workbook');
    Route::post('/admin/permintaan/{entry}/pengadaan/draft', [\App\Http\Controllers\ProcurementController::class, 'draft'])->name('admin.procurement.draft');
    Route::get('/admin/permintaan/{entry}/pengadaan/pdf', [\App\Http\Controllers\ProcurementController::class, 'pdf'])->name('admin.procurement.pdf');
    Route::post('/admin/revisi/{revision}/retry', [AdminController::class, 'retry'])->name('admin.retry');
    Route::get('/admin/revisi/{revision}/file/{file}', [AdminController::class, 'download'])->name('admin.download');
    Route::get('/admin/revisi/{revision}/email', [AdminController::class, 'emailPreview'])->name('admin.email-preview');
    Route::get('/admin/foto/{photo}', [PartRequestController::class, 'photo'])->name('admin.photo');
    Route::get('/admin/google/callback', [GoogleController::class, 'callback'])->name('google.callback');
    Route::get('/admin/google/{purpose}', [GoogleController::class, 'connect'])->name('google.connect');
});
