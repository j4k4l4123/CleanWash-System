<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\TrackingController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// Public Status Tracking (Cek Status / Resi Cucian tanpa login)
Route::get('/tracking', [TrackingController::class, 'index'])->name('tracking.index');
Route::get('/tracking/{kode_order}', [TrackingController::class, 'show'])->name('tracking.show');

// Authentication (Guest Only)
Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.post');
});

// Logout (Authenticated Only)
Route::post('/s/a1c9e4f2b7', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

// Protected Routes (Semua Pengguna Terotentikasi)
Route::middleware('auth')->group(function (): void {
    // Redirect root ke URL dashboard ter-obfuscate
    Route::get('/', fn () => redirect()->route('dashboard'));
    Route::get('/s/d4f8a2c9e1', [DashboardController::class, 'index'])->name('dashboard');

    // Order Cucian (Daftar Order bisa diakses Pekerja, Kasir, Admin)
    Route::get('/s/7b3e9c1a4f', [OrderController::class, 'index'])->name('orders.index');

    // Khusus Kasir & Admin (Role: Admin, Kasir)
    Route::middleware('role:admin,kasir')->group(function (): void {
        // Pelanggan (Customer Management — static routes before {customer})
        Route::get('/s/4e9a1f7c3b', [CustomerController::class, 'index'])->name('customers.index');
        Route::get('/s/4e9a1f7c3b/c5d8b2e4', [CustomerController::class, 'create'])->name('customers.create');
        Route::post('/s/4e9a1f7c3b/c5d8b2e4', [CustomerController::class, 'store'])->name('customers.store');
        Route::post('/s/4e9a1f7c3b/q2f7a9c6', [CustomerController::class, 'quickStore'])->name('customers.quick-store');
        Route::get('/s/4e9a1f7c3b/{customer}', [CustomerController::class, 'show'])->name('customers.show');
        Route::get('/s/4e9a1f7c3b/{customer}/e8a3c1d5', [CustomerController::class, 'edit'])->name('customers.edit');
        Route::put('/s/4e9a1f7c3b/{customer}', [CustomerController::class, 'update'])->name('customers.update');

        // Layanan (Lihat Katalog untuk Kasir & Admin)
        Route::get('/s/9c2d6f8a1e', [ServiceController::class, 'index'])->name('services.index');

        // Transaksi & Status Order (static create/store before {order})
        Route::get('/s/7b3e9c1a4f/c8a2f5d1', [OrderController::class, 'create'])->name('orders.create');
        Route::post('/s/7b3e9c1a4f/c8a2f5d1', [OrderController::class, 'store'])->name('orders.store');
        Route::get('/s/7b3e9c1a4f/{order}/e3b7d9a2', [OrderController::class, 'edit'])->name('orders.edit');
        Route::put('/s/7b3e9c1a4f/{order}', [OrderController::class, 'update'])->name('orders.update');
        Route::post('/s/7b3e9c1a4f/{order}/u6c4e8b1', [OrderController::class, 'updateStatus'])->name('orders.update-status');
        Route::get('/s/7b3e9c1a4f/{order}/p9d2a7f3', [OrderController::class, 'print'])->name('orders.print');

        // Pembayaran
        Route::get('/s/2a7c4e9b6d', [PaymentController::class, 'index'])->name('payments.index');
        Route::post('/s/7b3e9c1a4f/{order}/b5f1c8d2', [PaymentController::class, 'store'])->name('payments.store');
        Route::get('/s/2a7c4e9b6d/{payment}/r3e9a6b4', [PaymentController::class, 'receipt'])->name('payments.receipt');
    });

    // Detail Order Cucian (Bisa diakses Pekerja, Kasir, Admin)
    Route::get('/s/7b3e9c1a4f/{order}', [OrderController::class, 'show'])->name('orders.show');

    // Khusus Admin / Owner (Role: Admin)
    Route::middleware('role:admin')->group(function (): void {
        // Laporan Keuangan & Rekapitulasi
        Route::get('/s/6f1b8d4e2a', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/s/6f1b8d4e2a/p7c3f9a1', [ReportController::class, 'print'])->name('reports.print');

        // Kelola Petugas / Pengguna
        Route::get('/s/8d5a3c7f9b', [UserController::class, 'index'])->name('users.index');
        Route::get('/s/8d5a3c7f9b/c2e6b1d8', [UserController::class, 'create'])->name('users.create');
        Route::post('/s/8d5a3c7f9b/c2e6b1d8', [UserController::class, 'store'])->name('users.store');
        Route::get('/s/8d5a3c7f9b/{user}/e9d4a2f7', [UserController::class, 'edit'])->name('users.edit');
        Route::put('/s/8d5a3c7f9b/{user}', [UserController::class, 'update'])->name('users.update');
        Route::delete('/s/8d5a3c7f9b/{user}', [UserController::class, 'destroy'])->name('users.destroy');

        // Kelola Tarif & Tambah Layanan
        Route::get('/s/9c2d6f8a1e/c1b4e7a9', [ServiceController::class, 'create'])->name('services.create');
        Route::post('/s/9c2d6f8a1e/c1b4e7a9', [ServiceController::class, 'store'])->name('services.store');
        Route::get('/s/9c2d6f8a1e/{service}/e7f2b9c4', [ServiceController::class, 'edit'])->name('services.edit');
        Route::put('/s/9c2d6f8a1e/{service}', [ServiceController::class, 'update'])->name('services.update');
        Route::delete('/s/9c2d6f8a1e/{service}', [ServiceController::class, 'destroy'])->name('services.destroy');
        Route::post('/s/9c2d6f8a1e/{service}/t4a8d3e6', [ServiceController::class, 'toggle'])->name('services.toggle');

        // Tindakan Penghapusan Transaksi & Pelanggan
        Route::delete('/s/7b3e9c1a4f/{order}', [OrderController::class, 'destroy'])->name('orders.destroy');
        Route::delete('/s/4e9a1f7c3b/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');
    });
});
