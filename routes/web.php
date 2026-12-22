


<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\LeaveController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\OvertimeController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\ShiftChangeController;
use App\Http\Controllers\HRD\HRDController;
use App\Http\Controllers\HRD\HRDUserController;

/*
|--------------------------------------------------------------------------
| PJ CONTROLLER
|--------------------------------------------------------------------------
*/

use App\Http\Controllers\PJ\PJDashboardController;
use App\Http\Controllers\PJ\PJLeaveController;
use App\Http\Controllers\PJ\PJPermissionController;
use App\Http\Controllers\PJ\PJOvertimeController;
use App\Http\Controllers\PJ\PJShiftChangeController;
use App\Http\Controllers\PJ\PJShiftController;

/*
|--------------------------------------------------------------------------
| HRD CONTROLLER
|--------------------------------------------------------------------------
*/

use App\Http\Controllers\HRD\HRDDashboardController;
use App\Http\Controllers\HRD\HRDLeaveController;
use App\Http\Controllers\HRD\HRDPermissionController;
use App\Http\Controllers\HRD\HRDOvertimeController;
use App\Http\Controllers\HRD\ShiftManagementController;
use App\Http\Controllers\Admin\ApprovalFlowController;
use App\Http\Controllers\Admin\FaceAuditController;
use App\Http\Controllers\Admin\FaceSettingsController;
use App\Http\Controllers\Admin\AdminControlCenterController;
use App\Http\Controllers\Admin\PermissionMatrixController;
use App\Http\Controllers\Admin\HolidayCalendarController;
use App\Support\FaceSettings;
use App\Http\Controllers\FaceController;
use App\Http\Controllers\HRD\FaceReviewController;

/*
|--------------------------------------------------------------------------
| ROOT
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    return redirect('/dashboard');
});

/*
|--------------------------------------------------------------------------
| AUTH AREA
|--------------------------------------------------------------------------
*/

Route::middleware([
    'auth',
    'verified',
    'permission'
])->group(function () {

    /*
    |--------------------------------------------------------------------------
    | DASHBOARD
    |--------------------------------------------------------------------------
    */

    Route::get('/dashboard', [
        DashboardController::class,
        'index'
    ])->middleware('permission.pilot:group-a')->name('dashboard');

    /*
    |--------------------------------------------------------------------------
    | ATTENDANCE
    |--------------------------------------------------------------------------
    */

    /*
 * formerly: Route::view('/face', 'face')
 * Diubah menjadi closure agar halaman menerima radius & koordinat kantor dari
 * FaceSettings. Sebelumnya radius di-hardcode 200 meter di dalam face.blade.php,
 * sehingga mengubah radius di /admin/face-settings tidak berefek dan karyawan
 * ditolak pada jarak 243 meter walau radiusnya 5000 meter.
 */
Route::get('/face', function () {
    return view('face', [
        'officeLat' => FaceSettings::float('office.latitude'),
        'officeLng' => FaceSettings::float('office.longitude'),
        'officeRadius' => FaceSettings::float('office.radius_meters'),
        'officeName' => 'RS Mata PEK Eye Center',
    ]);
})
        ->middleware('auth')
        ->name('face');

    /*
    |--------------------------------------------------------------------------
    | IZIN
    |--------------------------------------------------------------------------
    */

    Route::get('/izin', [
        PermissionController::class,
        'create'
    ])->name('izin');

    Route::post('/izin', [
        PermissionController::class,
        'store'
    ])->name('izin.store');

    Route::get('/izin/history', [
        PermissionController::class,
        'history'
    ])->name('izin.history');

    // Revisi izin (hanya saat status pending / rejected) dari menu Riwayat
    Route::put('/izin/{id}', [
        PermissionController::class,
        'update'
    ])->name('izin.update');

    /*
    |--------------------------------------------------------------------------
    | CUTI
    |--------------------------------------------------------------------------
    */

    Route::get('/cuti', [
        LeaveController::class,
        'create'
    ])->name('cuti');

    Route::post('/cuti', [
        LeaveController::class,
        'store'
    ])->name('cuti.store');

    Route::get('/cuti/history', [
        LeaveController::class,
        'history'
    ])->name('cuti.history');

    // Revisi cuti (hanya saat status pending / rejected) dari menu Riwayat
    Route::put('/cuti/{id}', [
        LeaveController::class,
        'update'
    ])->name('cuti.update');

    /*
    |--------------------------------------------------------------------------
    | LEMBUR
    |--------------------------------------------------------------------------
    */

    Route::get('/lembur', [
        OvertimeController::class,
        'create'
    ])->name('lembur');

    Route::post('/lembur', [
        OvertimeController::class,
        'store'
    ])->name('lembur.store');

    Route::get('/lembur/history', [
        OvertimeController::class,
        'history'
    ])->name('lembur.history');

    // Revisi lembur (hanya saat status pending / rejected) dari menu Riwayat
    Route::put('/lembur/{id}', [
        OvertimeController::class,
        'update'
    ])->name('lembur.update');

    /*
    |--------------------------------------------------------------------------
    | ABSEN LEMBUR REALTIME (BUKTI KEHADIRAN)
    |--------------------------------------------------------------------------
    | Jam absen diambil dari waktu server; GPS + selfie jadi bukti. Aturan
    | jendela waktu & volume ada di App\Services\OvertimePunchService.
    */

    Route::get('/lembur-aktif', [
        OvertimeController::class,
        'activePunch'
    ])->middleware('throttle:60,1')->name('lembur.punch.active');

    Route::post('/lembur/{id}/mulai', [
        OvertimeController::class,
        'startPunch'
    ])->middleware('throttle:20,1')->name('lembur.punch.start');

    Route::post('/lembur/{id}/selesai', [
        OvertimeController::class,
        'finishPunch'
    ])->middleware('throttle:20,1')->name('lembur.punch.finish');

    // Koreksi jam nyata oleh PJ/HRD bila karyawan lupa absen
    Route::post('/lembur/{id}/koreksi', [
        OvertimeController::class,
        'correctPunch'
    ])->middleware('throttle:20,1')->name('lembur.punch.correct');

    /*
    |--------------------------------------------------------------------------
    | SHIFT CHANGE REQUEST (USER)
    |--------------------------------------------------------------------------
    */

    Route::get('/shift-change', [
        ShiftChangeController::class,
        'create'
    ])->name('shift-change.create');

    Route::post('/shift-change', [
        ShiftChangeController::class,
        'store'
    ])->name('shift-change.store');

    Route::get('/shift-change/history', [
        ShiftChangeController::class,
        'history'
    ])->name('shift-change.history');

    Route::get('/shift-change/get-shift', [
        ShiftChangeController::class,
        'getShiftByDate'
    ])->name('shift-change.get-shift');

    /*
    |--------------------------------------------------------------------------
    | HISTORY
    |--------------------------------------------------------------------------
    */

    Route::get('/history', [
        HistoryController::class,
        'index'
    ])->name('history');

    Route::get('/history/rekap', [
        HistoryController::class,
        'rekap'
    ])->name('history.rekap');

    /*
    |--------------------------------------------------------------------------
    | PROFILE
    |--------------------------------------------------------------------------
    */

    Route::get('/profile', [
        ProfileController::class,
        'edit'
    ])->name('profile.edit');

    Route::patch('/profile', [
        ProfileController::class,
        'update'
    ])->name('profile.update');

    Route::delete('/profile', [
        ProfileController::class,
        'destroy'
    ])->name('profile.destroy');

    /*
    |--------------------------------------------------------------------------
    | PJ AREA
    |--------------------------------------------------------------------------
    */

    Route::prefix('pj')
        ->middleware([
            'auth',
            'role:pj'
        ])
        ->group(function () {

            Route::get('/dashboard', [
                PJDashboardController::class,
                'index'
            ])->name('pj.dashboard');

            /*
            |--------------------------------------------------------------------------
            | CUTI
            |--------------------------------------------------------------------------
            */

            Route::get('/cuti', [
                PJLeaveController::class,
                'index'
            ])->name('pj.cuti');

            Route::post('/cuti/{id}/approve', [
                PJLeaveController::class,
                'approve'
            ])->name('pj.cuti.approve');

            Route::post('/cuti/{id}/reject', [
                PJLeaveController::class,
                'reject'
            ])->name('pj.cuti.reject');

            /*
            |--------------------------------------------------------------------------
            | IZIN
            |--------------------------------------------------------------------------
            */

            Route::get('/izin', [
                PJPermissionController::class,
                'index'
            ])->name('pj.izin');

            Route::post('/izin/{id}/approve', [
                PJPermissionController::class,
                'approve'
            ])->name('pj.izin.approve');

            Route::post('/izin/{id}/reject', [
                PJPermissionController::class,
                'reject'
            ])->name('pj.izin.reject');

            /*
            |--------------------------------------------------------------------------
            | LEMBUR
            |--------------------------------------------------------------------------
            */

            Route::get('/lembur', [
                PJOvertimeController::class,
                'index'
            ])->name('pj.lembur');

            Route::post('/lembur/{id}/approve', [
                PJOvertimeController::class,
                'approve'
            ])->name('pj.lembur.approve');

            Route::post('/lembur/{id}/reject', [
                PJOvertimeController::class,
                'reject'
            ])->name('pj.lembur.reject');

            /*
            |--------------------------------------------------------------------------
            | SHIFT CHANGE
            |--------------------------------------------------------------------------
            */

            Route::get('/shift-change', [
                PJShiftChangeController::class,
                'index'
            ])->name('pj.shift-change');

            Route::post('/shift-change/{id}/approve', [
                PJShiftChangeController::class,
                'approve'
            ])->name('pj.shift-change.approve');

            Route::post('/shift-change/{id}/reject', [
                PJShiftChangeController::class,
                'reject'
            ])->name('pj.shift-change.reject');
        });

    Route::middleware(['auth'])->group(function () {

        // Rute Unduh Cetak Dokumen PDF Resmi
        Route::get('/leaves/{id}/download-pdf', [LeaveController::class, 'downloadPdf'])->name('leaves.download-pdf');
        Route::get('/permissions/{id}/download-pdf', [PermissionController::class, 'downloadPdf'])->name('permissions.download-pdf');
        Route::get('/overtimes/{id}/download-pdf', [OvertimeController::class, 'downloadPdf'])->name('overtimes.download-pdf');

        // Tambahkan rute history index Anda jika belum ada
        // Route::get('/history', [HistoryController::class, 'index'])->name('history.index');
    });
    /*
    |--------------------------------------------------------------------------
    | HRD AREA
    |--------------------------------------------------------------------------
    */

    Route::prefix('hrd')->middleware(['auth', 'verified', 'permission'])->group(function () {
        Route::get('/users/approval', [HRDUserController::class, 'index'])->name('hrd.users.approval');
        Route::post('/users/{id}/approve', [HRDUserController::class, 'approve'])->name('hrd.users.approve');
        Route::post('/users/{id}/reset-password', [HRDUserController::class, 'resetPassword'])->name('hrd.users.reset-password');
    });
    Route::prefix('hrd')
        ->middleware([
            'auth',
            // Daftar role approver dibaca dari katalog tahap (role:approver),
            // sehingga tahap/role baru dari menu Alur Approval langsung bisa
            // membuka pusat approval tanpa mengubah daftar di file ini.
            'role:approver'
        ])
        ->name('hrd.')
        ->group(function () {

            /*
            |--------------------------------------------------------------------------
            | DASHBOARD APPROVAL
            |--------------------------------------------------------------------------
            | Hanya role approver (stage approval) yang dapat membuka halaman ini.
            | Setiap approver hanya melihat pengajuan pada tahapnya sendiri.
            */
            Route::get('/dashboard', [HRDDashboardController::class, 'index'])
                ->name('dashboard');

            /*
            |--------------------------------------------------------------------------
            | CUTI
            |--------------------------------------------------------------------------
            */

            Route::get('/cuti', [
                HRDLeaveController::class,
                'index'
            ])->name('cuti');

            Route::post('/cuti/{id}/approve', [
                HRDLeaveController::class,
                'approve'
            ])->name('cuti.approve');

            Route::post('/cuti/{id}/reject', [
                HRDLeaveController::class,
                'reject'
            ])->name('cuti.reject');

            /*
            |--------------------------------------------------------------------------
            | IZIN
            |--------------------------------------------------------------------------
            */
            Route::get('/izin', [
                HRDPermissionController::class,
                'index'
            ])->name('izin');

            Route::post('/izin/{id}/approve', [
                HRDPermissionController::class,
                'approve'
            ])->name('izin.approve');

            Route::post('/izin/{id}/reject', [
                HRDPermissionController::class,
                'reject'
            ])->name('izin.reject');

            /*
            |--------------------------------------------------------------------------
            | LEMBUR
            |--------------------------------------------------------------------------
            */

            Route::get('/lembur', [
                HRDOvertimeController::class,
                'index'
            ])->name('lembur');

            Route::post('/lembur/{id}/approve', [
                HRDOvertimeController::class,
                'approve'
            ])->name('lembur.approve');

            Route::post('/lembur/{id}/reject', [
                HRDOvertimeController::class,
                'reject'
            ])->name('lembur.reject');

        });

    /*
    |--------------------------------------------------------------------------
    | HRD ADMIN AREA (LAPORAN REKAP & ADMINISTRASI KEPEGAWAIAN)
    |--------------------------------------------------------------------------
    | Semua laporan rekap HRD hanya dapat diakses oleh HRD dan Direktur.
    */
    Route::prefix('hrd')
        ->middleware([
            'auth',
            'role:hrd,director'
        ])
        ->name('hrd.')
        ->group(function () {

            /*
            |--------------------------------------------------------------------------
            | REKAP & LAPORAN
            |--------------------------------------------------------------------------
            */
            Route::get('/rekap', [HRDController::class, 'index'])->name('rekap');
            Route::get('/rekap/telat', [HRDController::class, 'lateReport'])->name('rekap.telat');
            Route::get('/rekap/telat/export', [HRDController::class, 'exportLateReport'])->name('rekap.telat.export');
            Route::get('/export-excel', [HRDController::class, 'exportExcel'])->name('export.excel');
            Route::get('/tracking', [HRDController::class, 'tracking'])->name('tracking');

            Route::prefix('reports')->name('reports.')->group(function () {
                Route::get('/attendance/daily', [HRDController::class, 'reportAttendanceDaily'])->name('attendance.daily');
                Route::get('/absent/daily', [HRDController::class, 'reportAbsentDaily'])->name('absent.daily');
                Route::get('/leave', [HRDController::class, 'reportLeave'])->name('leave');
                Route::get('/permission', [HRDController::class, 'reportPermission'])->name('permission');
                Route::get('/overtime', [HRDController::class, 'reportOvertime'])->name('overtime');
                Route::get('/attendance/monthly', [HRDController::class, 'index'])->name('attendance.monthly');
                Route::get('/export', [HRDController::class, 'exportReport'])->name('export');
                // Detail pengajuan (dibuka dari tombol Status pada tabel rekap).
                Route::get('/{type}/detail/{id}', [HRDController::class, 'reportDetail'])
                    ->whereNumber('id')
                    ->name('detail');
            });

            /*
            |--------------------------------------------------------------------------
            | ADMINISTRASI KEPEGAWAIAN
            |--------------------------------------------------------------------------
            */
            Route::post('/update-leave-quota/{user}', [HRDController::class, 'updateLeaveQuota'])
                ->name('update.leave.quota');
        });

    Route::middleware(['auth', 'role:hrd,director'])->group(function () {

        Route::get('/hrd/calendar-events', [HRDController::class, 'calendarEvents'])
            ->name('hrd.calendar.events');

        Route::get(
            '/hrd/calendar/export',
            [HRDController::class, 'exportCalendar']
        )->name('hrd.calendar.export');

        Route::get(
            '/hrd/calendar/export-user/{user}',
            [HRDController::class, 'exportCalendarUser']
        )->name('hrd.calendar.export.user');

        Route::get('/hrd/calendar/export-all', [HRDController::class, 'exportCalendarAll']);

        /*
        |--------------------------------------------------------------------------
        | SHIFT
        |--------------------------------------------------------------------------
        */
        Route::get(
            '/hrd/employee-shifts/{user}',
            [HRDController::class, 'employeeShifts']
        )->name('hrd.employee.shifts');
    });
    Route::middleware(['auth'])->group(function () {
        // Rute Shift Umum (Bisa diakses user)
        Route::get('/shift', [ShiftController::class, 'index'])->name('shift.index');
        Route::get('/shift/employee/{user}/{year}/{month}', [PJShiftController::class, 'show'])
            ->whereNumber('year')
            ->whereNumber('month')
            ->middleware('verified')
            ->name('shift.employee');
        Route::get('/shift/employee/{user}/{year}/{month}/data', [PJShiftController::class, 'data'])
            ->whereNumber('year')
            ->whereNumber('month')
            ->middleware('verified')
            ->name('shift.employee.data');
        Route::post('/shift/employee/{user}/{year}/{month}/save', [PJShiftController::class, 'save'])
            ->whereNumber('year')
            ->whereNumber('month')
            ->middleware('verified')
            ->name('shift.employee.save');
        Route::post('/shift/assign', [ShiftController::class, 'assign'])
            ->middleware('permission')
            ->name('shift.assign');
        Route::post('/shift/bulk-assign', [ShiftController::class, 'bulkAssign'])
            ->middleware('permission')
            ->name('shift.bulk-assign');
        Route::post('/shift/weekly-assign', [ShiftController::class, 'weeklyAssign'])
            ->middleware('permission')
            ->name('shift.weekly-assign');
        Route::get('/shift/weekly-schedules',[ShiftController::class, 'weeklySchedules'])->name('shift.weekly-schedules');
        Route::get('/shifts/calendar-events', [ShiftController::class, 'calendarEvents'])->name('shift.calendar');

        // Rute Shift Management (Khusus HRD & Direktur)
        Route::prefix('hrd')->name('hrd.')->middleware('role:hrd,director')->group(function () {
            Route::get('/shifts', [ShiftManagementController::class, 'index'])->name('shifts.index');
            // Ubah POST menjadi PUT agar sinkron dengan @method('PUT') di Blade
            Route::put('/shifts/update/{id}', [ShiftManagementController::class, 'update'])->name('shifts.update');
            // Store tetap menggunakan POST
            Route::post('/shifts/store', [ShiftManagementController::class, 'store'])->name('shifts.store');
        });
        Route::get(
            '/hrd/calendar-employee/{user}',
            [HrdController::class, 'calendarEmployee']
        )->middleware('role:hrd,director');
    });
});

/*
|--------------------------------------------------------------------------
| FACE RECOGNITION (registrasi & scan wajah)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified', 'permission'])->group(function () {
    Route::get('/face/register', [FaceController::class, 'showRegisterPage'])->name('face.register');
    Route::post('/face/register', [FaceController::class, 'register'])->name('face.register.store');
    Route::delete('/face/register', [FaceController::class, 'resetFace'])->name('face.register.destroy');
    Route::post('/face/consent', [FaceController::class, 'consent'])->name('face.consent');
    Route::post('/face/consent/revoke', [FaceController::class, 'revokeConsent'])->name('face.consent.revoke');

    Route::get('/face/scan', [FaceController::class, 'showFacePage'])->name('face.scan');
    // Handler TERPISAH dari /api/device/face/scan (matchFace). Alasan:
    // matchFace fail-open setelah batas percobaan (kebijakan B3) sehingga
    // cocok untuk /face yang sudah jadi alur absen utama. Di /face/scan,
    // wajah yang DITOLAK tidak boleh menulis data absen sama sekali -
    // cukup diarahkan ke /face.
    Route::post('/face/scan', [FaceController::class, 'scanFace'])->name('face.scan.store');
});

/*
|--------------------------------------------------------------------------
| VERIFIKASI WAJAH OLEH HRD
|--------------------------------------------------------------------------
| Antrean absen yang wajahnya tidak dipastikan (zona abu / layanan mati /
| belum terdaftar) sehingga perlu ditinjau manusia.
*/
Route::middleware(['auth', 'verified', 'permission', 'role:hrd,director'])
    ->prefix('hrd/face')
    ->name('hrd.face.')
    ->group(function () {
        Route::get('/', [FaceReviewController::class, 'index'])->name('index');
        Route::post('/{attendance}/approve', [FaceReviewController::class, 'approve'])->name('approve');
        Route::post('/{attendance}/reject', [FaceReviewController::class, 'reject'])->name('reject');
    });

/*
|--------------------------------------------------------------------------
| ADMIN AREA - KONFIGURASI ALUR APPROVAL
|--------------------------------------------------------------------------
| Role `admin` mengatur alur approval (tree tahap, urutan, dan pemetaan role)
| lewat UI. Seluruh aturan ini dibaca runtime oleh
| App\Services\ApprovalFlowConfig, jadi tidak perlu ubah kode lagi.
|
*/

Route::middleware(['auth', 'verified', 'permission', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {

        Route::get('/approval-flows', [ApprovalFlowController::class, 'index'])
            ->name('approval-flows');

        // Katalog tahap
        Route::post('/approval-flows/stages', [ApprovalFlowController::class, 'storeStage'])
            ->name('approval-flows.stages.store');
        Route::put('/approval-flows/stages/{stage}', [ApprovalFlowController::class, 'updateStage'])
            ->name('approval-flows.stages.update');
        Route::patch('/approval-flows/stages/{stage}/toggle', [ApprovalFlowController::class, 'toggleStage'])
            ->name('approval-flows.stages.toggle');
        Route::delete('/approval-flows/stages/{stage}', [ApprovalFlowController::class, 'destroyStage'])
            ->name('approval-flows.stages.destroy');

        // Tree alur
        Route::post('/approval-flows', [ApprovalFlowController::class, 'storeFlow'])
            ->name('approval-flows.store');
        Route::put('/approval-flows/{flow}', [ApprovalFlowController::class, 'updateFlow'])
            ->name('approval-flows.update');
        Route::delete('/approval-flows/{flow}', [ApprovalFlowController::class, 'destroyFlow'])
            ->name('approval-flows.destroy');

        // Pemetaan role pengaju -> alur
        Route::post('/approval-flows/role-mappings', [ApprovalFlowController::class, 'storeRoleFlow'])
            ->name('approval-flows.role-mappings.store');
        Route::delete('/approval-flows/role-mappings/{roleFlow}', [ApprovalFlowController::class, 'destroyRoleFlow'])
            ->name('approval-flows.role-mappings.destroy');

        // Pulihkan konfigurasi bawaan sistem
        Route::post('/approval-flows/sync-defaults', [ApprovalFlowController::class, 'syncDefaults'])
            ->name('approval-flows.sync-defaults');

        /*----------------------------------------------------------
        | ADMIN AREA - KALENDER HARI LIBUR (Office 5 & Office 6)
        |----------------------------------------------------------
        | Hanya admin yang berwenang. Karyawan shift tidak terpengaruh.
        |----------------------------------------------------------*/
        Route::get('/holiday-calendar', [HolidayCalendarController::class, 'index'])->name('holiday-calendar.index');
        Route::get('/holiday-calendar/events', [HolidayCalendarController::class, 'events'])->name('holiday-calendar.events');
        Route::post('/holiday-calendar', [HolidayCalendarController::class, 'store'])->name('holiday-calendar.store');
        Route::put('/holiday-calendar/{holiday}', [HolidayCalendarController::class, 'update'])->name('holiday-calendar.update');
        Route::delete('/holiday-calendar/{holiday}', [HolidayCalendarController::class, 'destroy'])->name('holiday-calendar.destroy');
        Route::get('/holiday-calendar/summary', [HolidayCalendarController::class, 'summary'])->name('holiday-calendar.summary');
        Route::get('/holiday-calendar/employees', [HolidayCalendarController::class, 'affectedEmployees'])->name('holiday-calendar.employees');
    });

/*
|--------------------------------------------------------------------------
| ADMIN AREA - PENGATURAN FACE RECOGNITION
|--------------------------------------------------------------------------
| Threshold, maks percobaan, role bebas, retensi, dan endpoint layanan
| disimpan di tabel attendance_settings (bukan kode).
*/
Route::middleware(['auth', 'verified', 'permission', 'role:admin'])
    ->prefix('admin/face-settings')
    ->name('admin.face-settings.')
    ->group(function () {
        Route::get('/', [FaceSettingsController::class, 'index'])->name('index');
        Route::post('/', [FaceSettingsController::class, 'update'])->name('update');
        Route::post('/reset', [FaceSettingsController::class, 'reset'])->name('reset');
        Route::post('/test-service', [FaceSettingsController::class, 'testService'])->name('test-service');
        // Kendali proses microservice face recognition (start / stop / restart).
        // Daftar aksi dibatasi di controller lewat in_array, bukan dari input mentah.
        Route::post('/service/{action}', [FaceSettingsController::class, 'serviceControl'])
            ->whereIn('action', ['start', 'stop', 'restart'])
            ->name('service-control');
        Route::get('/audit', [FaceAuditController::class, 'index'])->name('audit');
        Route::post('/telegram-test', [FaceSettingsController::class, 'testTelegram'])->name('telegram-test');
        Route::post('/telegram-webhook-set', [FaceSettingsController::class, 'setTelegramWebhook'])->name('telegram-webhook-set');
    });

// Telegram Bot Webhook endpoint (CSRF excluded in bootstrap/app.php)
Route::post('/telegram/webhook', [\App\Http\Controllers\TelegramWebhookController::class, 'handle'])->name('telegram.webhook');

// Local/testing-only Admin Control Center. The default-off flag keeps the
// frozen production route baseline unchanged until explicitly enabled.
if (config('admin_control_center.enabled', false)) {
    Route::middleware(['auth', 'verified', 'role:admin'])
        ->get('/admin/control-center', [AdminControlCenterController::class, 'index'])
        ->name('admin.control-center');

    Route::middleware(['auth', 'verified', 'role:admin'])
        ->get('/admin/access-management', [PermissionMatrixController::class, 'index'])
        ->name('admin.access-management.index');

    Route::middleware(['auth', 'verified', 'role:admin'])
        ->get('/admin/access-management/roles/{role}', [PermissionMatrixController::class, 'editor'])
        ->name('admin.access-management.editor');

    Route::middleware(['auth', 'verified', 'role:admin'])
        ->post('/admin/access-management', [PermissionMatrixController::class, 'update'])
        ->name('admin.access-management.update');

    Route::middleware(['auth', 'verified', 'role:admin'])
        ->post('/admin/access-management/roles/{role}/batch', [PermissionMatrixController::class, 'saveBatch'])
        ->name('admin.access-management.batch');
}

require __DIR__ . '/auth.php';
