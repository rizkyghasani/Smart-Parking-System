<?php

use App\Http\Controllers\Api\ParkingController;
use App\Http\Controllers\Api\Admin\AuthController;
use App\Http\Controllers\Api\Admin\RevenueConfigController;
use App\Http\Controllers\Api\Admin\StaffManagementController;
use App\Http\Controllers\Api\Admin\AdminSlotManagementController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\Api\Admin\DashboardController;
use App\Http\Controllers\Api\Customer\AuthCustomerController;
use App\Http\Controllers\Api\Customer\CustomerDashboardController;
use App\Http\Controllers\Api\Customer\BalanceTopupController;
use App\Http\Controllers\Api\Staff\StaffController;
use App\Http\Controllers\Api\Admin\AdminTransactionController;
use App\Http\Controllers\Api\Admin\AdminNotificationController;
use App\Http\Controllers\Api\Admin\AdminReportController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes (prefix otomatis "/api")
|--------------------------------------------------------------------------
*/

// Autentikasi: data user yang sedang login (Sanctum)
Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Autentikasi: id, nama, dan role user yang sedang login (dipakai frontend untuk cek role)
Route::get('/auth/me', function (Request $request) {
    $u = $request->user();
    return response()->json([
        'success' => true,
        'data' => ['id' => $u->id, 'name' => $u->name, 'role' => $u->role],
    ]);
})->middleware('auth:sanctum');

/**
 * KIOSK GERBANG / OPERASIONAL PARKIR (publik) - /api/parking/...
 */
Route::prefix('parking')->group(function () {

    // Pemantauan slot: ambil seluruh slot beserta statusnya
    Route::get('/slots', [ParkingController::class, 'getSlots']);

    // Tap-In: alokasi slot terdekat (Dijkstra) dan buat transaksi parkir
    Route::post('/tap-in', [ParkingController::class, 'tapIn']);

    // Konfirmasi kendaraan: validasi plat hasil AI Service (FastAPI) terhadap slot
    Route::post('/validate', [ParkingController::class, 'validateSlot']);

    // Tap-Out: hitung durasi dan biaya, kosongkan slot, tampilkan kuitansi
    Route::post('/tap-out', [ParkingController::class, 'tapOut']);

    // Simulasi sensor slot (untuk pengujian prototype tanpa hardware)
    Route::post('/simulate-sensor', [ParkingController::class, 'simulateSensor']);

    // Tap-Out manual: permintaan bantuan petugas (via slot_id atau card_id)
    Route::post('/request-manual-tapout', [ParkingController::class, 'requestManualTapOut']);

    // Tap-Out manual: pratinjau transaksi dan biaya sebelum dikonfirmasi
    Route::post('/manual-tapout-preview', [ParkingController::class, 'previewManualTapOut']);
});

/**
 * AUTENTIKASI ADMIN & STAFF - /api/admin/auth/...
 */
Route::prefix('admin/auth')->group(function () {
    // Register Admin
    Route::post('/register', [AuthController::class, 'register']);
    // Login Dashboard Admin / Petugas
    Route::post('/login', [AuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        // Logout Admin / Petugas
        Route::post('/logout', [AuthController::class, 'logout']);
    });
});

/**
 * FITUR ADMIN - /api/admin/... (wajib login, role admin)
 */
Route::prefix('admin')->middleware('auth:sanctum', 'role:admin')->group(function () {

    // Notifikasi Pelanggaran: daftar, kirim ulang, dan hapus notifikasi
    Route::get('/notifications', [AdminNotificationController::class, 'index']);
    Route::post('/notifications/{id}/retrigger', [AdminNotificationController::class, 'retrigger']);
    Route::delete('/notifications/{id}', [AdminNotificationController::class, 'destroy']);

    // Riwayat verifikasi manual tap-out oleh petugas
    Route::get('/manual-verifications', [AdminTransactionController::class, 'manualVerificationHistory']);

    // Dashboard: ringkasan statistik (slot, transaksi, pendapatan)
    Route::get('/dashboard-stats', [DashboardController::class, 'getStats']);
    // Daftar seluruh transaksi parkir
    Route::get('/transactions', [AdminTransactionController::class, 'index']);

    // Konfigurasi Tarif: daftar tarif, tarif aktif terbaru, dan penetapan tarif baru
    Route::get('/revenue-config', [RevenueConfigController::class, 'index']);
    Route::get('/revenue-config/latest', [RevenueConfigController::class, 'getLatest']);
    Route::post('/revenue-config', [RevenueConfigController::class, 'store']);

    // Manajemen Akun Petugas: daftar, tambah, dan aktif/nonaktifkan akun
    Route::get('/staff', [StaffManagementController::class, 'index']);
    Route::post('/staff', [StaffManagementController::class, 'store']);
    Route::patch('/staff/{id}/toggle-status', [StaffManagementController::class, 'toggleStatus']);

    // Manajemen Slot Parkir: daftar, tambah, ubah, hapus, dan set status (available/maintenance)
    Route::get('/slots', [AdminSlotManagementController::class, 'index']);
    Route::post('/slots', [AdminSlotManagementController::class, 'store']);
    Route::put('/slots/{id}', [AdminSlotManagementController::class, 'update']);
    Route::delete('/slots/{id}', [AdminSlotManagementController::class, 'destroy']);
    Route::patch('/slots/{id}/status', [AdminSlotManagementController::class, 'updateStatus']);
    // Tambah pintu keluar (titik asal perhitungan Dijkstra)
    Route::post('/exits', [AdminSlotManagementController::class, 'storeExit']);

    // Manajemen Membership: cari customer, lihat detail, aktivasi/nonaktifkan, hapus
    Route::get('/members/customers', [MemberController::class, 'index']);
    Route::get('/members/customers/{id}', [MemberController::class, 'show']);
    Route::post('/members/customers/{id}/toggle', [MemberController::class, 'toggleMembership']);
    Route::delete('/members/{id}', [MemberController::class, 'destroy']);

    // Dashboard Revenue: laporan pendapatan, ekspor PDF dan Excel
    Route::get('/reports/revenue', [AdminReportController::class, 'revenueReport']);
    Route::get('/reports/revenue/export-pdf', [AdminReportController::class, 'exportPdf']);
    Route::get('/reports/revenue/export-excel', [AdminReportController::class, 'exportExcel']);
});

/**
 * FITUR PETUGAS PARKIR - /api/staff/... (wajib login, role staff)
 */
Route::prefix('staff')->middleware('auth:sanctum', 'role:staff')->group(function () {
    // Memantau Status Slot: data dashboard petugas
    Route::get('/dashboard', [StaffController::class, 'dashboard']);
    // Konfirmasi Kendaraan di Slot: daftar transaksi yang sedang aktif
    Route::get('/active-transactions', [StaffController::class, 'activeTransactions']);

    // Riwayat verifikasi manual tap-out
    Route::get('/manual-verifications', [StaffController::class, 'manualVerificationHistory']);

    // Tap-Out manual: dengan klik slot pada denah
    Route::post('/tap-out/{slotId}', [StaffController::class, 'manualTapOut']);

    // Tap-Out manual: dengan input plat nomor
    Route::post('/tap-out-by-plate', [StaffController::class, 'manualTapOutByPlate']);

    // Verifikasi tap-out untuk kendaraan tanpa plat / yang butuh verifikasi manual
    Route::post('/verify-tap-out', [StaffController::class, 'manualVerificationTapOut']);

    // Override Slot: sesuaikan slot dengan kondisi fisik (memicu notifikasi pelanggaran)
    Route::post('/override-slot', [StaffController::class, 'overrideSlot']);
    // Notifikasi petugas: daftar, tandai dibaca, dan bersihkan semua
    Route::get('/notifications', [StaffController::class, 'notifications']);
    Route::patch('/notifications/{id}/read', [StaffController::class, 'markNotificationRead']);
    Route::patch('/notifications/clear-all', [StaffController::class, 'clearAllNotifications']);
});

/**
 * FITUR CUSTOMER - /api/customer/...
 */
Route::prefix('customer')->group(function () {
    // Registrasi Customer
    Route::post('/register', [AuthCustomerController::class, 'register']);
    // Login Customer
    Route::post('/login', [AuthCustomerController::class, 'login']);

    // Wajib login, role customer
    Route::middleware('auth:sanctum', 'role:customer')->group(function () {
        // Logout Customer
        Route::post('/logout', [AuthCustomerController::class, 'logout']);
        // Customer Dashboard: slot, riwayat transaksi, dan status membership
        Route::get('/dashboard', [CustomerDashboardController::class, 'index']);
        // Tap-In dari ponsel (verifikasi plat via kamera / unggah foto)
        Route::post('/tap-in', [CustomerDashboardController::class, 'mobileTapIn']);
        // Tap-Out dari ponsel
        Route::post('/tap-out', [CustomerDashboardController::class, 'mobileTapOut']);

        // Saldo & Top-Up (simulasi QRIS / Virtual Account / Kartu Debit)
        Route::post('/topup/initiate', [BalanceTopupController::class, 'initiate']);   // buat permintaan top-up
        Route::post('/topup/{id}/confirm', [BalanceTopupController::class, 'confirm']); // konfirmasi pembayaran, saldo bertambah
        Route::get('/topup/history', [BalanceTopupController::class, 'history']);      // riwayat top-up
        Route::get('/topup/balance', [BalanceTopupController::class, 'balance']);      // cek saldo
    });
});