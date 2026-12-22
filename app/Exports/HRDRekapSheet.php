<?php

namespace App\Exports;

use App\Models\Attendance;
use App\Models\EmployeeShift;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\Permission;
use App\Models\User;
use App\Models\PermissionRange;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;

class HRDRekapSheet implements
    FromCollection,
    WithEvents,
    WithHeadings,
    WithColumnWidths,
    WithTitle
{
    protected $month;
    protected $role;
    protected $startDate;
    protected $endDate;
    protected $title;

    public function __construct(
        $month = null,
        $role = 'all',
        $startDate = null,
        $endDate = null,
        $title = null
    ) {
        $this->month = $month ?: now()->format('Y-m');
        $this->role = $role;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->title = $title;
    }

    public static function roleLabels(): array
    {
        return [
            'nurse' => 'PERAWAT',
            'nurse_ok' => 'PERAWAT OK',
            'pj_nurse' => 'PENANGGUNG JAWAB PERAWAT',
            'pj_nurse_ok' => 'PENANGGUNG JAWAB PERAWAT OK',
            'security' => 'SECURITY',
            'pj_security' => 'PENANGGUNG JAWAB SECURITY',
            'administrasi' => 'ADMINISTRASI',
            'pj_administrasi' => 'PENANGGUNG JAWAB ADMINISTRASI',
            'finance' => 'KEUANGAN',
            'pj_finance' => 'PENANGGUNG JAWAB KEUANGAN',
            'pharmacist' => 'APOTEKER',
            'pj_pharmacist' => 'PENANGGUNG JAWAB APOTEKER',
            'ro' => 'REFRAKSIONIS OPTISIEN',
            'pj_ro' => 'PENANGGUNG JAWAB REFRAKSIONIS OPTISIEN',
            'casemix' => 'CASEMIX',
            'pj_casemix' => 'PENANGGUNG JAWAB CASEMIX',
            'ipsrs' => 'IPSRS',
            'pj_ipsrs' => 'PENANGGUNG JAWAB IPSRS',
            'marketing' => 'MARKETING',
            'pj_marketing' => 'PENANGGUNG JAWAB MARKETING',
            'cs' => 'CLEANING SERVICE',
            'pj_cs' => 'PENANGGUNG JAWAB CLEANING SERVICE',
            'it' => 'IT',
            'hrd' => 'HRD',
            'medical_service' => 'MEDICAL SERVICE',
            'pipp' => 'PIPP',
            'director' => 'DIREKTUR',
            'head_pegawai' => 'KEPALA BAGIAN UMUM DAN KEPEGAWAIAN',
            'nutrition' => 'GIZI',
            'medical_record' => 'REKAM MEDIS',
            'creator' => 'KONTEN CREATOR',
        ];
    }

    public static function normalizeRole($role)
    {
        $role = strtolower((string) $role);
        $role = str_replace('pj_', '', $role);
        $role = str_replace('_ok', '', $role);

        return $role;
    }

    private static function dateLabel($date): string
    {
        return Carbon::parse($date)
            ->locale('id')
            ->translatedFormat('d/m/Y (l)');
    }

    public static function sheetTitleFor($role): string
    {
        $labels = self::roleLabels();

        $name = $labels[$role]
            ?? $labels[self::normalizeRole($role)]
            ?? strtoupper(str_replace('_', ' ', $role));

        $name = strtoupper($name);
        $name = str_replace(
            ['\\', '/', '?', '*', '[', ']', ':'],
            ' ',
            $name
        );

        return mb_substr(trim($name), 0, 31);
    }

    public function title(): string
    {
        return $this->title ?: self::sheetTitleFor($this->role);
    }

    private function resolvePeriod(): array
    {
        return [
            $this->startDate
                ? Carbon::parse($this->startDate)->startOfDay()
                : Carbon::parse($this->month . '-01')->startOfMonth(),

            $this->endDate
                ? Carbon::parse($this->endDate)->endOfDay()
                : Carbon::parse($this->month . '-01')->endOfMonth(),
        ];
    }

    public function headings(): array
    {
        return [
            'NAMA PEGAWAI',                       // A
            'UNIT / ROLE',                        // B
            'JAM ABSEN MASUK',                    // C
            'JAM ABSEN KELUAR',                   // D
            'JAM DINAS MASUK',                    // E
            'JAM DINAS KELUAR',                   // F
            'TOTAL JAM KERJA',                    // G
            'TANGGAL IZIN',                       // H
            'JAM IZIN',                           // I
            'TANGGAL CUTI',                       // J
            'RINCIAN TELAT PER HARI (MENIT)',     // K
            'TOTAL RINCIAN TELAT (MENIT)',        // L
            'DENDA KETERLAMBATAN',                // M
            'RINCIAN TIDAK ABSEN MASUK',           // N
            'RINCIAN TIDAK ABSEN KELUAR',          // O
            'RINCIAN ALPHA',                      // P
            'DENDA ABSEN',                        // Q
            'TOTAL DENDA',                        // R
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 35,
            'B' => 30,
            'C' => 22,
            'D' => 22,
            'E' => 22,
            'F' => 22,
            'G' => 18,
            'H' => 25,
            'I' => 15,
            'J' => 25,
            'K' => 30,
            'L' => 18,
            'M' => 22,
            'N' => 28,
            'O' => 28,
            'P' => 28,
            'Q' => 20,
            'R' => 20,
        ];
    }

    public function collection()
    {
        [$startDate, $endDate] = $this->resolvePeriod();

        $employeesQuery = User::whereNotIn('role', ['admin'])
            ->orderBy('name');

        $employees = $employeesQuery->get();

        if ($this->role !== 'all') {
            $employees = $employees->filter(function ($user) {
                return self::normalizeRole($user->role)
                    === self::normalizeRole($this->role);
            });
        }

        $roleLabels = self::roleLabels();

        // Hari libur bersama yang ditetapkan admin (hanya berlaku untuk office_5 & office_6).
        $adminHolidayDates = Holiday::datesInRange($startDate, $endDate);

        $rows = $employees->map(function ($employee) use (
            $startDate,
            $endDate,
            $roleLabels,
            $adminHolidayDates
        ) {

            /*
            |--------------------------------------------------------------------------
            | 1. AMBIL DATA ATTENDANCE
            |--------------------------------------------------------------------------
            */

            $attendances = Attendance::where(
                'user_id',
                $employee->id
            )
                ->whereBetween('tanggal', [
                    $startDate->format('Y-m-d'),
                    $endDate->format('Y-m-d'),
                ])
                ->orderBy('tanggal')
                ->get();

            $attendanceMap = $attendances->keyBy(
                fn ($attendance) => Carbon::parse(
                    $attendance->tanggal
                )->format('Y-m-d')
            );

            $attendanceDates = $attendances
                ->pluck('tanggal')
                ->map(fn ($date) => Carbon::parse($date)->format('Y-m-d'))
                ->unique()
                ->values();

            /*
            |--------------------------------------------------------------------------
            | 2. AMBIL DATA EMPLOYEE SHIFTS SATU KALI
            |--------------------------------------------------------------------------
            */

            $shifts = EmployeeShift::where(
                'user_id',
                $employee->id
            )
                ->whereBetween('shift_date', [
                    $startDate->format('Y-m-d'),
                    $endDate->format('Y-m-d'),
                ])
                ->orderBy('shift_date')
                ->get();

            $shiftMap = $shifts->keyBy(
                fn ($shift) => Carbon::parse(
                    $shift->shift_date
                )->format('Y-m-d')
            );

            /*
            |--------------------------------------------------------------------------
            | 3. JAM ABSEN DAN JAM DINAS
            |--------------------------------------------------------------------------
            */

            $detailDates = $attendanceDates
                ->merge(
                    $shifts->pluck('shift_date')
                        ->map(fn ($date) => Carbon::parse($date)->format('Y-m-d'))
                )
                ->unique()
                ->sort()
                ->values();

            $jamAbsenMasuk = [];
            $jamAbsenKeluar = [];
            $jamDinasMasuk = [];
            $jamDinasKeluar = [];

            foreach ($detailDates as $date) {

                $attendance = $attendanceMap->get($date);
                $shift = $shiftMap->get($date);

                $labelTanggal = Carbon::parse($date)->format('d/m');

                $jamAbsenMasuk[] = $labelTanggal . ': ' .
                    (
                        $attendance && $attendance->jam_masuk
                            ? Carbon::parse($attendance->jam_masuk)->format('H:i')
                            : '-'
                    );

                $jamAbsenKeluar[] = $labelTanggal . ': ' .
                    (
                        $attendance && $attendance->jam_keluar
                            ? Carbon::parse($attendance->jam_keluar)->format('H:i')
                            : '-'
                    );

                $jamDinasMasuk[] = $labelTanggal . ': ' .
                    (
                        $shift && $shift->start_time
                            ? Carbon::parse($shift->start_time)->format('H:i')
                            : '-'
                    );

                $jamDinasKeluar[] = $labelTanggal . ': ' .
                    (
                        $shift && $shift->end_time
                            ? Carbon::parse($shift->end_time)->format('H:i')
                            : '-'
                    );
            }

            /*
            |--------------------------------------------------------------------------
            | 4. INISIALISASI PERHITUNGAN
            |--------------------------------------------------------------------------
            */

            $hadir = 0;
            $telat = 0;
            $lateMinutes = 0;
            $totalWorkMinutes = 0;
            $lateDetails = [];

            $absentPenalty = 0;
            $absentInDates = [];
            $absentOutDates = [];
            $alphaDates = [];

            /*
            |--------------------------------------------------------------------------
            | 5. BATAS AKHIR ALPHA
            |--------------------------------------------------------------------------
            */

            $alphaEnd = $endDate->copy()->startOfDay();
            $today = Carbon::today()->startOfDay();

            if ($alphaEnd->gt($today)) {
                $alphaEnd = $today->copy();
            }

            /*
            |--------------------------------------------------------------------------
            | 6. PERHITUNGAN ATTENDANCE, TELAT, DAN DENDA
            |--------------------------------------------------------------------------
            */

            foreach ($attendances as $attendance) {

                $attendanceYmd = Carbon::parse(
                    $attendance->tanggal
                )->format('Y-m-d');

                $hasCheckIn = filled($attendance->jam_masuk);
                $hasCheckOut = filled($attendance->jam_keluar);

                if ($hasCheckIn) {
                    $hadir++;
                }

                // Ambil shift yang tanggalnya sama dengan attendance.
                $shift = $shiftMap->get($attendanceYmd);

                // Perhitungan keterlambatan.
                if ($shift && $hasCheckIn && $shift->start_time) {
                    try {
                        $jadwalMasuk = Carbon::parse($shift->start_time);
                        $jamMasuk = Carbon::parse($attendance->jam_masuk);

                        $selisih = $jadwalMasuk->diffInMinutes(
                            $jamMasuk,
                            false
                        );

                        // Toleransi 15 menit.
                        if ($selisih > 15) {
                            $telat++;

                            $actualLate = $selisih - 15;
                            $lateMinutes += $actualLate;

                            $lateDetails[] =
                                Carbon::parse($attendance->tanggal)->format('d/m')
                                . ': ' . $actualLate . ' mnt';
                        }
                    } catch (\Throwable $e) {
                        // Data waktu tidak valid tidak menggagalkan export.
                    }
                }

                // Perhitungan total jam kerja.
                if ($hasCheckIn && $hasCheckOut) {
                    try {
                        $masuk = Carbon::parse($attendance->jam_masuk);
                        $keluar = Carbon::parse($attendance->jam_keluar);

                        if ($keluar->lt($masuk)) {
                            $keluar->addDay();
                        }

                        $totalWorkMinutes += $masuk->diffInMinutes($keluar);
                    } catch (\Throwable $e) {
                        // Lewati data waktu tidak valid.
                    }
                }

                // Denda tidak absen masuk dan keluar.
                if (!$hasCheckIn && !$hasCheckOut) {
                    $absentPenalty += 100000;

                    $absentInDates[$attendanceYmd] =
                        self::dateLabel($attendanceYmd);

                    $absentOutDates[$attendanceYmd] =
                        self::dateLabel($attendanceYmd);

                } elseif (!$hasCheckIn) {
                    $absentPenalty += 50000;

                    $absentInDates[$attendanceYmd] =
                        self::dateLabel($attendanceYmd);

                } elseif (!$hasCheckOut) {
                    $absentPenalty += 50000;

                    $absentOutDates[$attendanceYmd] =
                        self::dateLabel($attendanceYmd);
                }
            }

            /*
            |--------------------------------------------------------------------------
            | 7. DATA IZIN
            |--------------------------------------------------------------------------
            */

            $izinList = PermissionRange::applyOverlapsPeriod(
                Permission::where('user_id', $employee->id)
                    ->where('status', 'approved'),
                $startDate,
                $endDate
            )
                ->orderBy('tanggal')
                ->get();

            $izinDateSet = collect(
                PermissionRange::datesWithin(
                    $izinList,
                    $startDate,
                    $endDate
                )
            )
                ->map(fn ($date) => Carbon::parse($date)->format('Y-m-d'))
                ->sort()
                ->unique()
                ->values();

            $izinDates = $izinDateSet
                ->map(fn ($date) => self::dateLabel($date))
                ->implode("\n");

            $izinMinutes = 0;

            foreach ($izinList as $izin) {
                if (!$izin->jam_mulai || !$izin->jam_selesai) {
                    continue;
                }

                try {
                    $mulai = Carbon::parse($izin->jam_mulai);
                    $selesai = Carbon::parse($izin->jam_selesai);

                    if ($selesai->lt($mulai)) {
                        $selesai->addDay();
                    }

                    $izinMinutes += $mulai->diffInMinutes($selesai);
                } catch (\Throwable $e) {
                    // Lewati jam izin yang tidak valid.
                }
            }

            $jamIzinText = $izinMinutes > 0
                ? sprintf(
                    '%02d:%02d',
                    floor($izinMinutes / 60),
                    $izinMinutes % 60
                )
                : '-';

            /*
            |--------------------------------------------------------------------------
            | 8. DATA CUTI
            |--------------------------------------------------------------------------
            */

            $leaves = Leave::where('user_id', $employee->id)
                ->where('status', 'approved')
                ->where('start_date', '<=', $endDate->format('Y-m-d'))
                ->where('end_date', '>=', $startDate->format('Y-m-d'))
                ->get();

            $cutiDateSet = collect();

            foreach ($leaves as $leave) {
                $cursor = Carbon::parse($leave->start_date)
                    ->max($startDate->copy()->startOfDay());

                $limit = Carbon::parse($leave->end_date)
                    ->min($endDate->copy()->startOfDay());

                while ($cursor->lte($limit)) {
                    $cutiDateSet->push($cursor->format('Y-m-d'));
                    $cursor->addDay();
                }
            }

            $cutiDateSet = $cutiDateSet
                ->sort()
                ->unique()
                ->values();

            $cutiDates = $cutiDateSet
                ->map(fn ($date) => self::dateLabel($date))
                ->implode("\n");

            /*
            |--------------------------------------------------------------------------
            | 9. PERHITUNGAN ALPHA
            |--------------------------------------------------------------------------
            */

            $workDates = collect();

            if ($startDate->copy()->startOfDay()->lte($alphaEnd)) {

                if ($employee->work_type === 'shift') {

                    $workDates = $shifts
                        ->filter(function ($shift) use ($alphaEnd) {
                            return Carbon::parse(
                                $shift->shift_date
                            )->startOfDay()->lte($alphaEnd);
                        })
                        ->pluck('shift_date')
                        ->map(fn ($date) => Carbon::parse($date)->format('Y-m-d'))
                        ->unique()
                        ->values();

                } elseif (
                    in_array(
                        $employee->work_type,
                        ['office_5', 'office_6'],
                        true
                    )
                ) {

                    $cursor = $startDate->copy()->startOfDay();

                    while ($cursor->lte($alphaEnd)) {

                        $day = $cursor->format('Y-m-d');
                        $isWorkday = $employee->work_type === 'office_5'
                            ? !$cursor->isWeekend()
                            : $cursor->dayOfWeek !== Carbon::SUNDAY;

                        if ($isWorkday && !$adminHolidayDates->contains($day)) {
                            $workDates->push($day);
                        }

                        $cursor->addDay();
                    }
                }
            }

            foreach ($workDates as $workDate) {

                if (
                    $attendanceDates->contains($workDate) ||
                    $izinDateSet->contains($workDate) ||
                    $cutiDateSet->contains($workDate)
                ) {
                    continue;
                }

                $absentPenalty += 100000;

                $alphaDates[$workDate] = self::dateLabel($workDate);
            }

            /*
            |--------------------------------------------------------------------------
            | 10. URUTKAN RINCIAN
            |--------------------------------------------------------------------------
            */

            ksort($absentInDates);
            ksort($absentOutDates);
            ksort($alphaDates);

            /*
            |--------------------------------------------------------------------------
            | 11. BARIS PEGAWAI - TEPAT 18 KOLOM (A:R)
            |--------------------------------------------------------------------------
            */

            $mainRow = [

                // A - NAMA PEGAWAI
                $employee->name,

                // B - UNIT / ROLE
                $roleLabels[$employee->role]
                    ?? strtoupper(str_replace('_', ' ', $employee->role)),

                // C - JAM ABSEN MASUK
                implode("\n", $jamAbsenMasuk),

                // D - JAM ABSEN KELUAR
                implode("\n", $jamAbsenKeluar),

                // E - JAM DINAS MASUK
                implode("\n", $jamDinasMasuk),

                // F - JAM DINAS KELUAR
                implode("\n", $jamDinasKeluar),

                // G - TOTAL JAM KERJA
                sprintf(
                    '%02d:%02d',
                    floor($totalWorkMinutes / 60),
                    $totalWorkMinutes % 60
                ),

                // H - TANGGAL IZIN
                $izinDates ?: '-',

                // I - JAM IZIN
                $jamIzinText,

                // J - TANGGAL CUTI
                $cutiDates ?: '-',

                // K - RINCIAN TELAT
                $lateDetails
                    ? implode("\n", $lateDetails)
                    : '-',

                // L - TOTAL MENIT TELAT
                $lateMinutes,

                // M - DENDA KETERLAMBATAN
                null,

                // N - TIDAK ABSEN MASUK
                $absentInDates
                    ? implode("\n", array_values($absentInDates))
                    : '-',

                // O - TIDAK ABSEN KELUAR
                $absentOutDates
                    ? implode("\n", array_values($absentOutDates))
                    : '-',

                // P - ALPHA
                $alphaDates
                    ? implode("\n", array_values($alphaDates))
                    : '-',

                // Q - DENDA ABSEN
                $absentPenalty,

                // R - TOTAL DENDA
                null,
            ];

            // Kembalikan satu baris pegawai.
            return [$mainRow];

        })->flatten(1)->values();

        /*
        |--------------------------------------------------------------------------
        | 12. BARIS TOTAL - TEPAT 18 KOLOM
        |--------------------------------------------------------------------------
        */

        $totalRow = [
            'TOTAL', // A
            '',      // B
            '',      // C
            '',      // D
            '',      // E
            '',      // F
            null,    // G - Total jam kerja
            '',      // H
            '',      // I
            '',      // J
            '',      // K
            null,    // L - Total menit telat
            null,    // M - Total denda keterlambatan
            '',      // N
            '',      // O
            '',      // P
            null,    // Q - Total denda absen
            null,    // R - Total seluruh denda
        ];

        return $rows->push($totalRow)->values();
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {

                $sheet = $event->sheet;

                // Sediakan 5 baris untuk kop surat.
                $sheet->insertNewRowBefore(1, 5);

                /*
                |--------------------------------------------------------------------------
                | KOP SURAT
                |--------------------------------------------------------------------------
                */

                $sheet->setCellValue(
                    'B1',
                    'RS MATA Pekanbaru Eye Center'
                );

                $sheet->setCellValue(
                    'B2',
                    'Jl. Soekarno Hatta No. 236 – Pekanbaru – Riau'
                );

                $sheet->setCellValue(
                    'B3',
                    'Telp. (0761) 7875191, 0811 7605191 Fax. (0761) 7875195'
                );

                $sheet->setCellValue(
                    'B4',
                    'www.pekanbarueyecenter.com'
                );

                [$periodStart, $periodEnd] = $this->resolvePeriod();

                $sheet->setCellValue(
                    'B5',
                    'Periode: '
                    . $periodStart->format('d/m/Y')
                    . ' s/d '
                    . $periodEnd->format('d/m/Y')
                );

                foreach (range(1, 5) as $row) {
                    $sheet->mergeCells("B{$row}:C{$row}");
                }

                $sheet->getStyle('B1')->getFont()
                    ->setBold(true)
                    ->setSize(16)
                    ->getColor()
                    ->setRGB('5a6ea8');

                $sheet->getStyle('B5')->getFont()
                    ->setBold(true)
                    ->setSize(11)
                    ->getColor()
                    ->setRGB('5a6ea8');

                $sheet->getStyle('B1:C5')
                    ->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                    ->setVertical(Alignment::VERTICAL_CENTER);

                $this->addLogo(
                    $sheet,
                    'A1',
                    public_path('images/rsprofile.png')
                );

                $this->addLogo(
                    $sheet,
                    'D1',
                    public_path('images/Picture1.png'),
                    180
                );

                /*
                |--------------------------------------------------------------------------
                | HEADING TABEL
                |--------------------------------------------------------------------------
                */

                $sheet->getStyle('A6:R6')->applyFromArray([
                    'font' => [
                        'bold' => true,
                        'color' => ['rgb' => 'FFFFFF'],
                        'size' => 11,
                    ],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => '1E40AF'],
                    ],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'vertical' => Alignment::VERTICAL_CENTER,
                        'wrapText' => true,
                    ],
                ]);

                $sheet->getRowDimension(6)->setRowHeight(35);

                $lastRow = $sheet->getHighestRow();

                /*
                |--------------------------------------------------------------------------
                | FORMULA DENDA
                |--------------------------------------------------------------------------
                |
                | L = Total menit telat
                | M = Denda keterlambatan
                | Q = Denda absen
                | R = Total denda
                |
                */

                for ($row = 7; $row < $lastRow; $row++) {

                    // Denda keterlambatan:
                    // Toleransi 30 menit.
                    // Setiap kelipatan 5 menit berikutnya Rp10.000.

                    $sheet->setCellValue(
                        'M' . $row,
                        sprintf(
                            '=IF($L%1$d<=30,0,CEILING(($L%1$d-30)/5,1)*10000)',
                            $row
                        )
                    );

                    // Total denda.
                    $sheet->setCellValue(
                        'R' . $row,
                        sprintf('=M%d+Q%d', $row, $row)
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | FORMAT ANGKA
                |--------------------------------------------------------------------------
                */

                $sheet->getStyle("L7:L{$lastRow}")
                    ->getNumberFormat()
                    ->setFormatCode('0');

                foreach (['M', 'Q', 'R'] as $column) {
                    $sheet->getStyle(
                        "{$column}7:{$column}{$lastRow}"
                    )
                        ->getNumberFormat()
                        ->setFormatCode('"Rp"#,##0');
                }

                /*
                |--------------------------------------------------------------------------
                | BARIS TOTAL
                |--------------------------------------------------------------------------
                */

                $sheet->setCellValue(
                    'A' . $lastRow,
                    'TOTAL'
                );

                $sheet->getStyle("A{$lastRow}:R{$lastRow}")
                    ->applyFromArray([
                        'fill' => [
                            'fillType' => Fill::FILL_SOLID,
                            'startColor' => ['rgb' => 'DBEAFE'],
                        ],
                        'font' => [
                            'bold' => true,
                        ],
                    ]);

                if ($lastRow > 7) {

                    // Total jam kerja (kolom G).
                    $jamSum = [];
                    $mntSum = [];

                    for ($r = 7; $r < $lastRow; $r++) {

                        $jamSum[] = sprintf(
                            'IFERROR(VALUE(LEFT($G%d,FIND(":",$G%d)-1)),0)',
                            $r,
                            $r
                        );

                        $mntSum[] = sprintf(
                            'IFERROR(VALUE(MID($G%d,FIND(":",$G%d)+1,2)),0)',
                            $r,
                            $r
                        );
                    }

                    $totalJamExpr = '(' . implode('+', $jamSum) . ')';
                    $totalMntExpr = '(' . implode('+', $mntSum) . ')';

                    $sheet->setCellValue(
                        'G' . $lastRow,
                        sprintf(
                            '=TEXT(%s+INT(%s/60),"00")&":"&TEXT(MOD(%s,60),"00")',
                            $totalJamExpr,
                            $totalMntExpr,
                            $totalMntExpr
                        )
                    );

                    // Total menit keterlambatan.
                    $sheet->setCellValue(
                        'L' . $lastRow,
                        sprintf('=SUM(L7:L%d)', $lastRow - 1)
                    );

                    // Total denda keterlambatan.
                    $sheet->setCellValue(
                        'M' . $lastRow,
                        sprintf('=SUM(M7:M%d)', $lastRow - 1)
                    );

                    // Total denda absen.
                    $sheet->setCellValue(
                        'Q' . $lastRow,
                        sprintf('=SUM(Q7:Q%d)', $lastRow - 1)
                    );

                    // Total seluruh denda.
                    $sheet->setCellValue(
                        'R' . $lastRow,
                        sprintf('=SUM(R7:R%d)', $lastRow - 1)
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | BORDER DAN ALIGNMENT
                |--------------------------------------------------------------------------
                */

                $sheet->getStyle("A6:R{$lastRow}")
                    ->applyFromArray([
                        'borders' => [
                            'allBorders' => [
                                'borderStyle' => Border::BORDER_THIN,
                                'color' => ['rgb' => 'CCCCCC'],
                            ],
                        ],
                        'alignment' => [
                            'vertical' => Alignment::VERTICAL_CENTER,
                        ],
                    ]);

                $sheet->getStyle("A7:R{$lastRow}")
                    ->getAlignment()
                    ->setWrapText(true);

                $sheet->getStyle("C7:R{$lastRow}")
                    ->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                    ->setVertical(Alignment::VERTICAL_CENTER)
                    ->setWrapText(true);

                /*
                |--------------------------------------------------------------------------
                | TINGGI BARIS OTOMATIS
                |--------------------------------------------------------------------------
                */

                for ($row = 7; $row < $lastRow; $row++) {

                    $maxLines = 1;

                    foreach (
                        ['C', 'D', 'E', 'F', 'H', 'J', 'K', 'N', 'O', 'P']
                        as $column
                    ) {

                        $value = (string) $sheet
                            ->getCell($column . $row)
                            ->getValue();

                        $maxLines = max(
                            $maxLines,
                            substr_count($value, "\n") + 1
                        );
                    }

                    if ($maxLines > 1) {
                        $sheet->getRowDimension($row)
                            ->setRowHeight(16 * $maxLines);
                    }
                }

                /*
                |--------------------------------------------------------------------------
                | PENGATURAN CETAK
                |--------------------------------------------------------------------------
                */

                $sheet->getPageSetup()->setFitToWidth(1);
                $sheet->getPageSetup()->setFitToPage(true);
            },
        ];
    }

    private function addLogo(
        $sheet,
        $coordinate,
        $path,
        ?int $offsetX = null
    ) {
        if (!file_exists($path)) {
            return;
        }

        $drawing = new Drawing();

        $drawing->setPath($path);
        $drawing->setHeight(50);
        $drawing->setCoordinates($coordinate);

        if ($offsetX !== null) {
            $drawing->setOffsetX($offsetX);
        }

        $drawing->setWorksheet($sheet->getDelegate());
    }
}
