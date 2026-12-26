<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Holiday;
use App\Models\Permission;
use App\Models\User;
use App\Support\FaceResult;
use App\Support\FaceSettings;
use App\Support\PermissionRange;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Satu-satunya tempat logika punch absensi (check-in / check-out).
 *
 * Sebelumnya logika ini diduplikasi di `AttendanceController::store()` dan
 * `FaceController::matchFace()`, sehingga rawan berbeda hasil antara jalur
 * biasa dan jalur wajah. Sekarang keduanya memakai service ini.
 *
 * Yang ditangani: validasi GPS (opsional sesuai jalur pemanggil), jadwal hari
 * ini termasuk shift lintas tengah malam, jendela check-in / check-out dan
 * masa tenggang, status hadir / terlambat, serta menit lembur hasil absensi.
 *
 * Verifikasi wajah tidak dilakukan di sini; pemanggil sudah melakukannya lalu
 * menempelkan hasilnya lewat attachFaceResult().
 */
class AttendancePunchService
{
    public function __construct(
        private readonly ScheduleService $scheduleService = new ScheduleService(),
    ) {
    }

    /**
     * @param array{latitude?: ?float, longitude?: ?float, accuracy?: ?float} $context
     * @return array<string, mixed> payload JSON siap kirim
     */
    public function punch(User $user, array $context = [], bool $requireGps = false): array
    {
        $now = Carbon::now();

        if ($requireGps) {
            if ($error = $this->validateGps($context)) {
                return $error;
            }
        }

        $schedule = $this->scheduleService->getTodaySchedule($user);

        if (!$schedule) {
            // Hari libur admin hanya berlaku untuk karyawan non-shift (office_5 & office_6).
            $adminHoliday = in_array($user->work_type, ['office_5', 'office_6'], true)
                ? Holiday::findByDate($now)
                : null;

            $message = $adminHoliday
                ? 'Hari ini adalah hari libur (' . $adminHoliday->name . '). Anda tidak diwajibkan melakukan absensi.'
                : 'Hari ini anda libur, namun tetap dapat melakukan scan.';

            // Hari libur, tapi tetap izinkan UI menampilkan tombol scan.
            // Mengembalikan status OK dengan flag khusus agar UI tidak menon-aktifkan.
            return $this->ok($message, [
                'type' => 'libur',
                'allow_scan' => true,
                'holiday_name' => $adminHoliday?->name,
            ]);
        }

        $shiftStart = $schedule['shift_start'];
        $shiftEnd = $schedule['shift_end'];
        $shiftDate = $schedule['shift_date'];
        $graceMinutes = $schedule['grace_minutes'] ?? ScheduleService::DEFAULT_GRACE_MINUTES;
        $lateLimit = $shiftStart->copy()->addMinutes($graceMinutes);

        // Device hanya menjadi metadata audit. Kegagalan evaluasi tidak boleh
        // menghentikan punch, termasuk saat migrasi device belum aktif.
        $context = $this->withDeviceMetadata($user, $context);

        // Absensi memakai tanggal mulai shift (bukan hari kalender) supaya
        // shift lintas tengah malam menemukan baris yang sama.
        $attendance = Attendance::where('user_id', $user->id)
            ->where('tanggal', $shiftDate)
            ->orderByDesc('jam_masuk')
            ->first();

        // --- MODIFIKASI: Cek status absen saat ini ---
        $hasCheckIn = $attendance && $attendance->jam_masuk;
        $hasCheckOut = $attendance && $attendance->jam_keluar;

        // Batas waktu 2 jam setelah scheduled_checkin
        $twoHoursAfterCheckin = $shiftStart->copy()->addHours(2);

        // Jika belum ada record absen untuk hari ini → buat baru
        if (!$attendance) {
            // Jika lebih dari 2 jam setelah scheduled_checkin → catat sebagai check-out (jam_keluar)
            if ($now->gt($twoHoursAfterCheckin)) {
                return $this->checkOutWithoutCheckIn($user, $context, $now, $shiftStart, $shiftEnd, $shiftDate);
            }
            return $this->independentPunch($user, $context, $now, $shiftStart, $shiftEnd, $shiftDate, $lateLimit, null);
        }

        // Jika sudah ada record:
        // - Jika sudah punya check-out → cek apakah user ingin check-in lagi (buat record baru)
        // - Jika hanya punya check-in → izinkan check-out
        // - Jika hanya punya check-out → izinkan check-in

        if ($hasCheckOut && !$hasCheckIn) {
            // Sudah check-out tapi blum check-in → tidak boleh check-out lagi
            // Hanya boleh check-in baru (bila lebih dari 2 jam setelah scheduled_checkin)
            if ($now->gt($twoHoursAfterCheckin)) {
                return $this->independentPunch($user, $context, $now, $shiftStart, $shiftEnd, $shiftDate, $lateLimit, 'check_in');
            }
            return $this->fail('Anda sudah check-out hari ini', 403);
        }

        if ($hasCheckIn && $hasCheckOut) {
            // Sudah ada kedua-check-in dan check-out → cek apakah hari baru atau ingin ulang
            // Untuk sekarang: kembalikan error, atau bisa dibuat record baru untuk hari berikutnya
            return $this->fail('Anda sudah melakukan check-in dan check-out hari ini', 403);
        }

        if ($hasCheckIn && !$hasCheckOut) {
            // Sudah check-in tapi blum check-out → izinkan check-out
            return $this->checkOut($user, $attendance, $now, $shiftEnd, $context);
        }

        // Fallback (seharusnya tidak tercapai)
        return $this->fail('Status absen tidak dikenali', 403);
    }

    /**
     * Punch independen: bisa check-in maupun check-out tanpa ketergantungan.
     * Jika $direction adalah 'check_in', akan membuat record baru dengan jam_masuk.
     * Jika $direction adalah 'check_out', akan update record existente dengan jam_keluar.
     * Jika null, logika akan menentukan berdasarkan apa yang belum terisi.
     */
    private function independentPunch(
        User $user,
        array $context,
        Carbon $now,
        Carbon $shiftStart,
        Carbon $shiftEnd,
        string $shiftDate,
        Carbon $lateLimit,
        ?string $direction
    ): array {
        // Jika direction adalah check_out dan attendance sudah punya jam_masuk, lanjutkan ke check-out
        if ($direction === 'check_out') {
            // Cek apakah attendance sudah ada jam_masuk-nya
            $attendance = Attendance::where('user_id', $user->id)
                ->where('tanggal', $shiftDate)
                ->first();

            if ($attendance && $attendance->jam_masuk) {
                return $this->checkOut($user, $attendance, $now, $shiftEnd, $context);
            }
        }

        // Jika direction adalah check_in atau tidak ada direction yang spesifik,
        // buat attendance baru dengan jam_masuk
        $status = 'hadir';
        $lateMinutes = 0;

        $attendance = Attendance::create([
            'user_id' => $user->id,
            ...$this->deviceColumnData($context),
            'tanggal' => $shiftDate,
            'jam_masuk' => $now,
            'latitude' => $context['latitude'] ?? null,
            'longitude' => $context['longitude'] ?? null,
            'status' => $status,
            'late_minutes' => $lateMinutes,
            'scheduled_checkin' => $shiftStart,
            'scheduled_checkout' => $shiftEnd,
        ]);

        $message = 'Check In berhasil';

        return $this->ok($message, [
            'type' => 'checkin',
            'status' => $status,
            'late_minutes' => $lateMinutes,
            'attendance_id' => $attendance->id,
            ...$this->deviceWarning($context),
        ]);
    }

    /**
     * Catat check-out tanpa check-in terlebih dahulu (digunakan bila lebih dari 2 jam
     * setelah scheduled_checkin).
     *
     * @return array<string, mixed>
     */
    private function checkOutWithoutCheckIn(
        User $user,
        array $context,
        Carbon $now,
        Carbon $shiftStart,
        Carbon $shiftEnd,
        string $shiftDate
    ): array {
        $attendance = Attendance::create([
            'user_id' => $user->id,
            ...$this->deviceColumnData($context),
            'tanggal' => $shiftDate,
            'jam_keluar' => $now,
            'latitude' => $context['latitude'] ?? null,
            'longitude' => $context['longitude'] ?? null,
            'status' => 'hadir',
            'late_minutes' => 0,
            'scheduled_checkin' => $shiftStart,
            'scheduled_checkout' => $shiftEnd,
        ]);

        return $this->ok('Check Out berhasil (terlambat lebih dari 2 jam dari scheduled check-in)', [
            'type' => 'checkout',
            'attendance_id' => $attendance->id,
            ...$this->deviceWarning($context),
        ]);
    }

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private function checkIn(
        User $user,
        array $context,
        Carbon $now,
        Carbon $shiftStart,
        Carbon $shiftEnd,
        string $shiftDate,
        Carbon $lateLimit
    ): array {
        $checkinStart = $shiftStart->copy()->subHours(ScheduleService::EARLY_CHECKIN_HOURS);
        $checkinEnd = $shiftStart->copy()->addHours(ScheduleService::LATE_CHECKIN_HOURS);

        /*
        |----------------------------------------------------------------------
        | IZIN TERLAMBAT MASUK MEMBUKA ABSEN MASUK SAMPAI JAM SELESAI IZIN
        |
        | Izin "terlambat masuk" yang sudah disetujui menggeser batas akhir
        | check-in ke `jam_selesai` izin (bila lebih akhir dari aturan normal),
        | dan absen yang masuk pada rentang izin tidak tercatat "terlambat".
        |----------------------------------------------------------------------
        */
        $lateArrivalUntil = $this->lateArrivalUntil($user, $shiftDate);
        $extendedByPermission = $lateArrivalUntil !== null && $lateArrivalUntil->gt($checkinEnd);

        if ($extendedByPermission) {
            $checkinEnd = $lateArrivalUntil;
        }

        if ($now->lt($checkinStart)) {
            return $this->fail(
                'Belum masuk jam absensi (absensi dibuka mulai '
                . ScheduleService::EARLY_CHECKIN_HOURS . ' jam sebelum jam masuk)',
                403
            );
        }

        if ($now->gt($checkinEnd)) {
            $message = $extendedByPermission
                ? 'Diluar jam checkin (absen masuk ditutup jam '
                    . $checkinEnd->format('H:i') . ' sesuai izin terlambat masuk)'
                : 'Diluar jam checkin (maksimal '
                    . ScheduleService::LATE_CHECKIN_HOURS . ' jam setelah jam masuk)';

            return $this->fail($message, 403);
        }

        $status = 'hadir';
        $lateMinutes = 0;

        $allowedByPermission = $lateArrivalUntil !== null && $now->lte($lateArrivalUntil);

        if ($now->gt($lateLimit) && !$allowedByPermission) {
            $status = 'terlambat';
            $lateMinutes = (int) round($lateLimit->diffInMinutes($now));
        }

        $attendance = Attendance::create([
            'user_id' => $user->id,
            ...$this->deviceColumnData($context),
            'tanggal' => $shiftDate,
            'jam_masuk' => $now,
            'latitude' => $context['latitude'] ?? null,
            'longitude' => $context['longitude'] ?? null,
            'status' => $status,
            'late_minutes' => $lateMinutes,
            'scheduled_checkin' => $shiftStart,
            'scheduled_checkout' => $shiftEnd,
        ]);

        $message = $status === 'terlambat'
            ? 'Check In berhasil (Terlambat ' . $lateMinutes . ' menit)'
            : 'Check In berhasil';

        return $this->ok($message, [
            'type' => 'checkin',
            'status' => $status,
            'late_minutes' => $lateMinutes,
            'attendance_id' => $attendance->id,
            ...$this->deviceWarning($context),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function checkOut(User $user, Attendance $attendance, Carbon $now, Carbon $shiftEnd, array $context): array
    {
        $checkoutTime = $shiftEnd->copy()->subMinutes(ScheduleService::CHECKOUT_GRACE_MINUTES / 2);

        /*
        |----------------------------------------------------------------------
        | IZIN PULANG CEPAT MEMBUKA ABSEN PULANG LEBIH AWAL
        |----------------------------------------------------------------------
        | Contoh: masuk 08.00 dengan izin "pulang lebih awal" 11.00-12.00 yang
        | sudah disetujui -> absen pulang dibuka dari jam 11.00 (jam MULAI
        | izin), bukan menunggu mendekati jam pulang shift. Izin hanya memper-
        | cepat pembukaan: bila tidak ada izin, atau jam izin lebih akhir
        | daripada jam buka normal, aturan lama tetap berlaku.
        */
        $permissionTime = $this->earlyCheckoutOpenAt(
            $user,
            Carbon::parse($attendance->tanggal)->format('Y-m-d')
        );
        $openedByPermission = $permissionTime !== null;

        // Jika user punya izin pulang lebih early yang approved,
        // gunakan jam izin tersebut sebagai batas checkout (tanpa perlu dibandingkan dengan checkoutTime default)
        if ($openedByPermission) {
            $checkoutTime = $permissionTime;
        } else {
            // Jika tidak adaizin, gunakan setengah dari grace period standar
            // agar check-out lebih mudah dibuka walaupun sudah lewat jam shift
            $checkoutTime = $shiftEnd->copy()->subMinutes(ScheduleService::CHECKOUT_GRACE_MINUTES / 2);
        }

        if ($now->lt($checkoutTime)) {
            // Menampilkan pesan berapa menit lagi hingga checkout dibuka
            $minutesUntil = round($checkoutTime->diffInMinutes($now));
            $message = $openedByPermission
                ? 'Belum waktu checkout (absen pulang dibuka jam '
                    . $checkoutTime->format('H:i') . ' sesuai izin pulang lebih awal)'
                : 'Belum waktu checkout (baru bisa ' . $minutesUntil . ' menit sebelum jam pulang)';

            return $this->fail($message, 200, ['http_status' => 200]);
        }

        $overtimeMinutes = $now->gt($shiftEnd) ? $shiftEnd->diffInMinutes($now) : 0;

        $attendance->update([
            'jam_keluar' => $now,
            'overtime_minutes' => $overtimeMinutes,
            ...$this->deviceColumnData($context),
        ]);

        return $this->ok(
            $overtimeMinutes > 0
                ? 'Check Out berhasil (Lembur ' . $overtimeMinutes . ' menit)'
                : 'Check Out berhasil',
            [
                'type' => 'checkout',
                'overtime_minutes' => $overtimeMinutes,
                'attendance_id' => $attendance->id,
                ...$this->deviceWarning($context),
            ]
        );
    }

    /**
     * Evaluasi device bersifat fail-open. UUID dari browser adalah metadata,
     * bukan faktor autentikasi dan tidak boleh menjadi gerbang absensi.
     *
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private function withDeviceMetadata(User $user, array $context): array
    {
        $context['device_id'] = null;
        $context['device_unverified'] = false;
        $context['device_uuid_present'] = filled($context['device_uuid'] ?? null);

        try {
            $service = app(DeviceBindingService::class);

            if (!$service->isEnabled()) {
                return $context;
            }

            $evaluation = $service->evaluate($user, $context['device_uuid'] ?? null);
            $context['device_id'] = $evaluation['device_id'] ?? null;
            $context['device_unverified'] = !($evaluation['known'] ?? false)
                || !($evaluation['verified'] ?? false);
        } catch (Throwable $exception) {
            // Pencatatan device tidak boleh membuat absensi gagal.
            Log::warning('Device evaluation failed during attendance punch', [
                'user_id' => $user->id,
                'exception' => $exception::class,
            ]);
            $context['device_unverified'] = true;
        }

        return $context;
    }

    /** @param array<string, mixed> $context */
    private function deviceColumnData(array $context): array
    {
        if (!Schema::hasColumn('attendances', 'device_id')) {
            return [];
        }

        return ['device_id' => $context['device_id'] ?? null];
    }

    /** @param array<string, mixed> $context */
    private function deviceWarning(array $context): array
    {
        return ($context['device_unverified'] ?? false)
            && ($context['device_uuid_present'] ?? false)
            ? [
                'device_unverified' => true,
                'warning' => 'Perangkat belum terverifikasi; absensi tetap tercatat untuk peninjauan.',
            ]
            : [];
    }

    /**
     * Jam dibukanya absen pulang menurut izin "pulang lebih awal" yang sudah
     * disetujui dan menutup tanggal absen tsb.
     *
     * @return Carbon|null jam mulai izin (mis. 11.00), atau null bila tidak ada
     */
    public function earlyCheckoutOpenAt(User $user, string $date): ?Carbon
    {
        $permissions = PermissionRange::applyOverlapsPeriod(
            Permission::where('user_id', $user->id)
                ->where('status', 'approved')
                ->whereNotNull('jam_mulai'),
            $date,
            $date
        )->orderBy('jam_mulai')->get();

        foreach ($permissions as $permission) {
            if (!$permission->isEarlyLeave()) {
                continue;
            }

            try {
                // Pembukaan izin selalu jatuh pada tanggal absen yang sama
                // (jenis ini hanya memakai satu tanggal).
                return Carbon::parse($date . ' ' . trim((string) $permission->jam_mulai));
            } catch (\Throwable $e) {
                continue;
            }
        }

        return null;
    }

    /**
     * Batas akhir absen masuk menurut izin "terlambat masuk" yang sudah
     * disetujui dan menutup tanggal absen tsb.
     *
     * Bila ada beberapa izin tumpang tindih, diambil jam selesai paling
     * akhir (gabungan hak izinnya).
     *
     * @return Carbon|null jam selesai izin (mis. 12.00), atau null bila tidak ada
     */
    private function lateArrivalUntil(User $user, string $date): ?Carbon
    {
        $permissions = PermissionRange::applyOverlapsPeriod(
            Permission::where('user_id', $user->id)
                ->where('status', 'approved')
                ->whereNotNull('jam_selesai'),
            $date,
            $date
        )->get();

        $until = null;

        foreach ($permissions as $permission) {
            if (!$permission->isLateArrival()) {
                continue;
            }

            try {
                $closeAt = Carbon::parse($date . ' ' . trim((string) $permission->jam_selesai));

                // Rentang jam melewati tengah malam: jam selesai jatuh
                // keesokan hari bila lebih kecil daripada jam mulai.
                if ($permission->jam_mulai
                    && $closeAt->lt(Carbon::parse($date . ' ' . trim((string) $permission->jam_mulai)))
                ) {
                    $closeAt->addDay();
                }
            } catch (\Throwable $e) {
                continue;
            }

            if ($until === null || $closeAt->gt($until)) {
                $until = $closeAt;
            }
        }

        return $until;
    }
/**
     * Cek akurasi & radius GPS terhadap titik kantor (dari FaceSettings).
     *
     * @param array<string, mixed> $context
     * @return array<string, mixed>|null payload error, null bila aman
     */
    public function validateGps(array $context): ?array
    {
        $accuracy = $context['accuracy'] ?? null;

        if ($accuracy !== null && (float) $accuracy > 200) {
            return $this->fail(
                'GPS tidak akurat, aktifkan GPS (' . round((float) $accuracy) . ' meter)',
                403
            );
        }

        $latitude = $context['latitude'] ?? null;
        $longitude = $context['longitude'] ?? null;

        if ($latitude === null || $longitude === null) {
            return $this->fail('Lokasi tidak terbaca, izinkan akses lokasi.', 403);
        }

        $radius = FaceSettings::float('office.radius_meters');

        if ($radius <= 0) {
            return null; // radius 0 berarti validasi GPS dimatikan.
        }

        $distance = self::distanceBetween(
            (float) FaceSettings::float('office.latitude'),
            (float) FaceSettings::float('office.longitude'),
            (float) $latitude,
            (float) $longitude
        );

        if ($distance > $radius) {
            return $this->fail(
                'Anda berada di luar radius kantor (' . round($distance, 2) . ' meter)',
                403,
                ['distance' => round($distance, 2)]
            );
        }

        return null;
    }

    /** Jarak dua titik koordinat dalam meter (rumus Haversine). */
    public static function distanceBetween(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6372000;

        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return $earthRadius * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * Tempelkan hasil verifikasi wajah pada baris attendance terakhir.
     *
     * Dipanggil setelah punch sukses supaya bukti wajah ikut tersimpan.
     */
    public function attachFaceResult(User $user, FaceResult $result, ?string $imagePath = null): void
    {
        try {
            $attendance = Attendance::where('user_id', $user->id)
                ->orderByDesc('id')
                ->first();

            if (!$attendance) {
                return;
            }

            $attendance->update([
                'face_image' => $imagePath ?? $attendance->face_image,
                'face_score' => $result->score,
                'face_match' => $result->toMatchColumn(),
                'face_method' => $result->method,
                'face_verified_at' => $result->status === FaceResult::EXEMPT ? null : Carbon::now(),
            ]);
        } catch (\Throwable $e) {
            // Bukti wajah tidak boleh menggagalkan absensi.
            Log::warning('FacePunch: gagal menyimpan bukti wajah', ['error' => $e->getMessage()]);
        }
    }

    /**
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private function ok(string $message, array $extra = []): array
    {
        return array_merge(['success' => true, 'message' => $message], $extra);
    }

    /**
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private function fail(string $message, int $status = 403, array $extra = []): array
    {
        return array_merge(['success' => false, 'message' => $message], $extra);
    }
}
