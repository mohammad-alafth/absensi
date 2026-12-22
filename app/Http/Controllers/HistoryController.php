<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Attendance;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\Permission;
use App\Models\Overtime;
use App\Models\EmployeeShift;
use App\Support\PermissionRange;
use App\Support\SubmissionStatus;
use Carbon\Carbon;

class HistoryController extends Controller
{
    public function index()
    {
        $userId = auth()->id();
        $today = Carbon::today();
        $monthStart = $today->copy()->startOfMonth()->toDateString();
        $monthEnd = $today->copy()->endOfMonth()->toDateString();
        $currentMonthLabel = $today->translatedFormat('F Y');

        /*
        |--------------------------------------------------------------------------
        | Hanya bulan berjalan
        |--------------------------------------------------------------------------
        */

        $years = collect([$today->year]);

        /*
        |--------------------------------------------------------------------------
        | LEAVES / PERMISSIONS / OVERTIMES BULAN BERJALAN
        |--------------------------------------------------------------------------
        | Hanya 3 query total (sebelumnya 3 query x jumlah tahun karena
        | whereYear + selectRaw YEAR() yang tidak memakai index).
        | Struktur hasil tetap sama: $data[$tahun] berisi data terbaru dulu.
        |--------------------------------------------------------------------------
        */

        $leaves = Leave::where('user_id', $userId)
            ->whereDate('start_date', '<=', $monthEnd)
            ->whereDate('end_date', '>=', $monthStart)
            ->latest()
            ->get()
            ->groupBy(fn($item) => (int) Carbon::parse($item->start_date)->year)
            ->all();

        $permissions = Permission::where('user_id', $userId)
            ->whereDate('tanggal', '<=', $monthEnd)
            ->where(function ($query) use ($monthStart): void {
                $query->whereDate('tanggal_selesai', '>=', $monthStart)
                    ->orWhereNull('tanggal_selesai');
            })
            ->latest()
            ->get()
            ->groupBy(fn($item) => (int) Carbon::parse($item->tanggal)->year)
            ->all();

        $overtimes = Overtime::where('user_id', $userId)
            ->whereBetween('overtime_date', [$monthStart, $monthEnd])
            ->latest()
            ->get()
            ->groupBy(fn($item) => (int) Carbon::parse($item->overtime_date)->year)
            ->all();

        /*
        |--------------------------------------------------------------------------
        | NAMA APPROVER (satu query untuk seluruh pengajuan, tanpa N+1)
        |--------------------------------------------------------------------------
        */

        SubmissionStatus::primeApproverNames(array_merge(
            collect($leaves)->flatten(1)->all(),
            collect($permissions)->flatten(1)->all(),
            collect($overtimes)->flatten(1)->all()
        ));

        /*
        |--------------------------------------------------------------------------
        | RETURN VIEW
        |--------------------------------------------------------------------------
        */

        return view('history.index', compact(
            'years',
            'leaves',
            'permissions',
            'overtimes',
            'currentMonthLabel'
        ));
    }

    /*
    |--------------------------------------------------------------------------
    | REKAP ABSEN PRIBADI (PER BULAN + FILTER HARI INI / TANGGAL SEBELUMNYA)
    |--------------------------------------------------------------------------
    */
    public function rekap(Request $request)
    {
        $user  = auth()->user();
        $today = Carbon::today();

        /*
        |--------------------------------------------------------------------------
        | FILTER BULAN (Y-m) - default bulan berjalan
        |--------------------------------------------------------------------------
        */
        $month = (string) $request->query('bulan', $today->format('Y-m'));

        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $month = $today->format('Y-m');
        }

        /*
        |--------------------------------------------------------------------------
        | FILTER TANGGAL (mode=tanggal) -> hari ini / tanggal sebelumnya
        |--------------------------------------------------------------------------
        */
        $selectedDay = null;

        if ($request->query('mode') === 'tanggal') {
            try {
                $selectedDay = Carbon::parse(
                    $request->query('tanggal', $today->format('Y-m-d'))
                )->startOfDay();

                // Tidak boleh menampilkan tanggal masa depan
                if ($selectedDay->gt($today)) {
                    $selectedDay = $today->copy();
                }
            } catch (\Throwable $e) {
                $selectedDay = null;
            }

            // Tanggal dipilih => ikutkan bulan pada tanggal tsb.
            if ($selectedDay) {
                $month = $selectedDay->format('Y-m');
            }
        }

        /*
        |--------------------------------------------------------------------------
        | RENTANG PERIODE BULAN & RENTANG FILTER
        |--------------------------------------------------------------------------
        */
        $periodStart = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        $periodEnd   = $periodStart->copy()->endOfMonth();

        // Rentang filter existing: satu hari saat mode=tanggal, satu bulan saat
        // mode bulanan. $rows tetap dipotong ke rentang ini setelah baris
        // kalender dibangun.
        if ($selectedDay) {
            $rangeStart = $selectedDay->copy();
            $rangeEnd   = $selectedDay->copy();
        } else {
            $rangeStart = $periodStart->copy();
            $rangeEnd   = $periodEnd->copy();
        }

        // Query data selalu satu bulan penuh agar Calendar Matrix lengkap,
        // termasuk saat filter tanggal aktif.
        $dateStart = $periodStart->format('Y-m-d');
        $dateEnd   = $periodEnd->format('Y-m-d');

        // Hari libur admin dalam rentang (tampilan informatif karyawan;
        // tidak mengubah jadwal karyawan shift).
        $adminHolidays = Holiday::inRange($dateStart, $dateEnd)->keyBy('date');

        /*
        |--------------------------------------------------------------------------
        | KUMPULKAN DATA ABSEN / JADWAL / CUTI / IZIN
        |--------------------------------------------------------------------------
        */
        $attendanceList = Attendance::where('user_id', $user->id)
            ->whereBetween('tanggal', [$dateStart, $dateEnd])
            ->orderBy('tanggal')
            ->get()
            ->keyBy('tanggal');

        $employeeShifts = EmployeeShift::with('shift:id,name')
            ->where('user_id', $user->id)
            ->whereBetween('shift_date', [$dateStart, $dateEnd])
            ->get()
            ->keyBy('shift_date');

        $approvedLeaves = Leave::where('user_id', $user->id)
            ->where('status', 'approved')
            ->where('start_date', '<=', $dateEnd)
            ->where('end_date', '>=', $dateStart)
            ->get();

        // Izin multi-hari menempati `tanggal` s/d `tanggal_selesai`:
        // seluruh tanggal dalam rentang dipetakan, bukan hanya hari pertama.
        $approvedPermissions = PermissionRange::applyOverlapsPeriod(
            Permission::where('user_id', $user->id)
                ->where('status', 'approved'),
            $dateStart,
            $dateEnd
        )->get();

        $permissionByDate = PermissionRange::mapByDate(
            $approvedPermissions,
            $dateStart,
            $dateEnd
        );

        // Jenis izin yang dianggap "sehari penuh tidak masuk"
        $fullDayPermitTypes = [
            'izin pribadi',
            'sakit',
            'keperluan keluarga',
            'dinas luar',
        ];

        /*
        |--------------------------------------------------------------------------
        | BANGUN BARIS KALENDER (SELALU SATU BULAN PENUH)
        |--------------------------------------------------------------------------
        | $calendarRows dipakai Calendar Matrix. Aturan status, jam, dan catatan
        | tetap sama persis dengan rekap existing.
        */
        $calendarRows = [];
        $cursor = $periodStart->copy();

        while ($cursor->lte($periodEnd)) {
            $dateStr  = $cursor->format('Y-m-d');
            $isFuture = $cursor->gt($today);
            $isToday  = $cursor->isSameDay($today);

            $attendance = $attendanceList->get($dateStr);
            $shiftRow   = $employeeShifts->get($dateStr);
            $permit     = $permissionByDate[$dateStr] ?? null;

            // Cuti disetujui yang menutup tanggal ini
            $leaveCover = null;

            foreach ($approvedLeaves as $leave) {
                if ($dateStr >= $leave->start_date && $dateStr <= $leave->end_date) {
                    $leaveCover = $leave;
                    break;
                }
            }

            // Jadwal kerja tanggal ini (null = tidak ada jadwal / libur-off)
            $schedule = $this->resolveDaySchedule($user, $cursor, $shiftRow);

            $isPermitFullDay = $permit
                && in_array(strtolower($permit->jenis), $fullDayPermitTypes);

            /*
            |--------------------------------------------------------------------------
            | Tentukan status hari tsb
            |--------------------------------------------------------------------------
            */
            $kind = 'off';
            $note = null;

            if ($attendance) {
                if ($attendance->status === 'terlambat') {
                    $kind = 'terlambat';
                    $note = 'Terlambat ' . (int) $attendance->late_minutes . ' menit';
                } else {
                    $kind = 'hadir';
                }

                // Anotasi izin/dinas luar walau tetap hadir
                if ($permit) {
                    $note = ($note ? $note . ' • ' : '') . ucwords($permit->jenis);

                    // Izin pulang cepat ikut menampilkan durasi jam sesuai
                    // surat pengajuan (mis. izin 08.00-10.00 -> "Izin 2 jam").
                    if ($permit->isEarlyLeave() && $permit->duration_label) {
                        $note .= ' • Izin ' . $permit->duration_label;
                    }
                }
            } elseif ($leaveCover) {
                $kind = 'cuti';
                $note = $leaveCover->leave_type;
            } elseif ($isPermitFullDay) {
                $kind = 'izin';
                $note = ucwords($permit->jenis);
            } elseif ($schedule) {
                if ($isFuture) {
                    $kind = 'terjadwal';
                    $note = 'Shift terjadwal';
                } elseif ($isToday) {
                    $kind = 'belum_absen';
                    $note = 'Belum melakukan absen';
                } else {
                    $kind = 'alpa';
                    $note = 'Tanpa keterangan';
                }
            } else {
                if ($isFuture) {
                    $kind = 'off_future';
                } else {
                    $kind = 'off';
                    $note = 'Tidak ada jadwal (Libur/Off)';
                }
            }

            // Anotasi hari libur admin untuk karyawan (informative;
            // tidak mengubah jadwal kerja, tidak memengaruhi hitungan rekap).
            if (! $attendance && isset($adminHolidays[$dateStr])) {
                $note = $adminHolidays[$dateStr]->name;
            }

            // Jam masuk / keluar
            $masuk = $attendance?->jam_masuk
                ? Carbon::parse($attendance->jam_masuk)->format('H:i')
                : null;

            $keluar = $attendance?->jam_keluar
                ? Carbon::parse($attendance->jam_keluar)->format('H:i')
                : null;

            $checkoutPending = $attendance
                && !$attendance->jam_keluar
                && !$isFuture;

            $calendarRows[] = [
                'date_str'         => $dateStr,
                'date_label'       => $cursor->format('j') . ' ' . $this->indoMonthName($cursor->month),
                'day_name'         => $this->indoDayName($cursor),
                'is_today'         => $isToday,
                'is_future'        => $isFuture,
                'schedule'         => $schedule,
                'status'           => $kind,
                'status_label'     => $this->statusLabel($kind),
                'note'             => $note,
                'masuk'            => $masuk,
                'keluar'           => $keluar,
                'checkout_pending' => $checkoutPending,
            ];

            $cursor->addDay();
        }

        /*
        |--------------------------------------------------------------------------
        | PERTAHANKAN $ROWS SESUAI FILTER EXISTING
        |--------------------------------------------------------------------------
        | Mode bulanan: seluruh bulan. Mode tanggal: satu tanggal. Dengan cara
        | ini test/perilaku $rows tidak berubah, sementara $calendarRows selalu
        | lengkap untuk Calendar Matrix.
        */
        $rangeStartDate = $rangeStart->format('Y-m-d');
        $rangeEndDate   = $rangeEnd->format('Y-m-d');

        $rows = array_values(array_filter(
            $calendarRows,
            fn (array $row) => $row['date_str'] >= $rangeStartDate
                && $row['date_str'] <= $rangeEndDate
        ));

        /*
        |--------------------------------------------------------------------------
        | HITUNG RINGKASAN (RUMUS TETAP SAMA)
        |--------------------------------------------------------------------------
        */
        $counts = [
            'hadir'     => 0,
            'terlambat' => 0,
            'cuti'      => 0,
            'izin'      => 0,
            'alpa'      => 0,
            'off'       => 0,
            'terjadwal' => 0,
        ];

        // Hitung summary hanya untuk tanggal <= hari ini
        foreach ($rows as $row) {
            if (!$row['is_future'] && $row['status'] !== 'belum_absen') {
                if (isset($counts[$row['status']])) {
                    $counts[$row['status']]++;
                }
            }
        }

        /*
        |--------------------------------------------------------------------------
        | PERSENTASE KEHADIRAN (dari hari kerja tanpa cuti/izin)
        |--------------------------------------------------------------------------
        */
        $masukTotal    = $counts['hadir'] + $counts['terlambat'];
        $wajibHadir    = $masukTotal + $counts['alpa'];
        $presentPercent = $wajibHadir > 0
            ? (int) round($masukTotal / $wajibHadir * 100)
            : null;

        /*
        |--------------------------------------------------------------------------
        | NAVIGASI BULAN & POSISI GRID KALENDER
        |--------------------------------------------------------------------------
        */
        $prevMonth = $periodStart->copy()->subMonthNoOverflow()->format('Y-m');
        $nextMonth = $periodStart->copy()->addMonthNoOverflow()->format('Y-m');

        // Senin = 1 ... Minggu = 7; grid Calendar Matrix dimulai Senin.
        $leadingBlankCount = $periodStart->dayOfWeekIso - 1;
        $cellCount = $leadingBlankCount + count($calendarRows);
        $trailingBlankCount = (7 - ($cellCount % 7)) % 7;

        $periodLabel = $this->indoMonthName($periodStart->month)
            . ' ' . $periodStart->format('Y');

        /*
        |--------------------------------------------------------------------------
        | RETURN VIEW
        |--------------------------------------------------------------------------
        */
        return view('history.rekap', compact(
            'user',
            'today',
            'month',
            'selectedDay',
            'periodStart',
            'periodEnd',
            'rangeStart',
            'rangeEnd',
            'prevMonth',
            'nextMonth',
            'periodLabel',
            'rows',
            'calendarRows',
            'leadingBlankCount',
            'trailingBlankCount',
            'counts',
            'presentPercent'
        ));
    }

    /*
    |--------------------------------------------------------------------------
    | Tentukan jadwal kerja untuk satu tanggal tertentu.
    | - work_type 'shift'    : bersumber dari tabel employee_shifts.
    | - work_type 'office_5' : Senin-Jumat 08.00-17.00.
    | - work_type 'office_6' : Senin-Jumat 08.00-16.00, Sabtu 08.00-13.00.
    | - null berarti libur / off (tidak ada jadwal).
    |--------------------------------------------------------------------------
    */
    private function resolveDaySchedule($user, Carbon $date, $employeeShift)
    {
        if ($user->work_type === 'shift') {
            if (!$employeeShift) {
                return null;
            }

            $shift = $employeeShift->shift;

            return [
                'name'      => optional($shift)->name ?? 'Shift',
                'start'     => $employeeShift->start_time ?? optional($shift)->start_time,
                'end'       => $employeeShift->end_time ?? optional($shift)->end_time,
                'type'      => 'shift',
                'overnight' => (bool) $employeeShift->is_overnight,
            ];
        }

        $dayOfWeekIso = (int) $date->dayOfWeekIso; // 1=Senin ... 7=Minggu

        if ($user->work_type === 'office_5') {
            if (\App\Models\Holiday::isAdminHoliday($date)) {
                return null;
            }

            if ($dayOfWeekIso > 5) {
                return null;
            }

            return [
                'name'      => 'Office',
                'start'     => '08:00:00',
                'end'       => '17:00:00',
                'type'      => 'office',
                'overnight' => false,
            ];
        }

        if ($user->work_type === 'office_6') {
            if (\App\Models\Holiday::isAdminHoliday($date)) {
                return null;
            }

            if ($dayOfWeekIso === 7) {
                return null;
            }

            // Sabtu jam kerja setengah hari (08.00 - 13.00)
            $end = $dayOfWeekIso === 6 ? '13:00:00' : '16:00:00';

            return [
                'name'      => 'Office',
                'start'     => '08:00:00',
                'end'       => $end,
                'type'      => 'office',
                'overnight' => false,
            ];
        }

        return null;
    }

    /*
    |--------------------------------------------------------------------------
    | HELPERS LABEL BAHASA INDONESIA
    |--------------------------------------------------------------------------
    */
    private function indoDayName(Carbon $date): string
    {
        $days = [
            'Minggu',
            'Senin',
            'Selasa',
            'Rabu',
            'Kamis',
            'Jumat',
            'Sabtu',
        ];

        return $days[$date->dayOfWeek] ?? '';
    }

    private function indoMonthName(int $month): string
    {
        $months = [
            1  => 'Januari',
            2  => 'Februari',
            3  => 'Maret',
            4  => 'April',
            5  => 'Mei',
            6  => 'Juni',
            7  => 'Juli',
            8  => 'Agustus',
            9  => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];

        return $months[$month] ?? $month;
    }

    private function statusLabel(string $kind): string
    {
        return match ($kind) {
            'hadir'       => 'Hadir',
            'terlambat'   => 'Terlambat',
            'cuti'        => 'Cuti',
            'izin'        => 'Izin',
            'alpa'        => 'Alpa',
            'belum_absen' => 'Belum Absen',
            'terjadwal'   => 'Terjadwal',
            'off'         => 'Libur / Off',
            default       => 'Libur / Off',
        };
    }
}
