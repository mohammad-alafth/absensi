<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\HolidayRequest;
use App\Models\Holiday;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class HolidayCalendarController extends Controller
{
    /**
     * Halaman Calendar Matrix Hari Libur (admin).
     */
    public function index()
    {
        return view('admin.holiday-calendar.index');
    }

    /**
     * Data kalender JSON untuk bulan dan tahun tertentu.
     *
     * @return JsonResponse
     */
    public function events(Request $request): JsonResponse
    {
        $year = (int) $request->query('year', now()->year);
        $month = (int) $request->query('month', $request->query('bulan', now()->month));

        $year = max(1970, min(2100, $year ?: now()->year));
        $month = max(1, min(12, $month ?: now()->month));

        $start = Carbon::create($year, $month, 1)->startOfMonth()->format('Y-m-d');
        $end   = Carbon::create($year, $month, 1)->endOfMonth()->format('Y-m-d');

        $holidays = Holiday::inRange($start, $end)
            ->load('creator:id,name')
            ->keyBy(fn (Holiday $h) => $h->date->format('Y-m-d'));

        return response()->json([
            'year'  => $year,
            'month' => $month,
            'holidays' => $holidays->map(fn (Holiday $h) => [
                'id'          => $h->id,
                'date'        => $h->date->format('Y-m-d'),
                'name'        => $h->name,
                'description' => $h->description,
                'created_by'  => optional($h->creator)->name,
                'creator'     => optional($h->creator)->name,
            ])->values(),
        ]);
    }

    /**
     * Simpan hari libur baru.
     */
    public function store(HolidayRequest $request): JsonResponse
    {
        $data = $request->validated();

        try {
            $holiday = DB::transaction(function () use ($data): Holiday {
                return Holiday::create(array_merge($data, [
                    'created_by' => auth()->id(),
                ]));
            });

            $holiday->load('creator:id,name');

            return response()->json([
                'success' => true,
                'message' => 'Hari libur berhasil ditetapkan.',
                'holiday' => [
                    'id'          => $holiday->id,
                    'date'        => $holiday->date->format('Y-m-d'),
                    'name'        => $holiday->name,
                    'description' => $holiday->description,
                    'created_by'  => optional($holiday->creator)->name,
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('HolidayCalendarController@store: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan hari libur.',
            ], 500);
        }
    }

    /**
     * Update hari libur yang ada.
     */
    public function update(HolidayRequest $request, Holiday $holiday): JsonResponse
    {
        $data = $request->validated();

        try {
            DB::transaction(function () use ($holiday, $data): void {
                $holiday->update($data);
            });

            $holiday->refresh()->load('creator:id,name');

            return response()->json([
                'success' => true,
                'message' => 'Hari libur berhasil diperbarui.',
                'holiday' => [
                    'id'          => $holiday->id,
                    'date'        => $holiday->date->format('Y-m-d'),
                    'name'        => $holiday->name,
                    'description' => $holiday->description,
                    'created_by'  => optional($holiday->creator)->name,
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('HolidayCalendarController@update: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal memperbarui hari libur.',
            ], 500);
        }
    }

    /**
     * Hapus hari libur.
     */
    public function destroy(Holiday $holiday): JsonResponse
    {
        try {
            DB::transaction(function () use ($holiday): void {
                $holiday->delete();
            });

            return response()->json([
                'success' => true,
                'message' => 'Hari libur berhasil dihapus.',
            ]);
        } catch (\Throwable $e) {
            Log::error('HolidayCalendarController@destroy: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus hari libur.',
            ], 500);
        }
    }

    /**
     * Ringkasan hari libur dalam satu tahun untuk admin.
     *
     * @return JsonResponse
     */
    public function summary(Request $request): JsonResponse
    {
        $year = (int) $request->query('year', now()->year);
        $year = max(1970, min(2100, $year ?: now()->year));

        $start = Carbon::create($year, 1, 1)->startOfYear()->format('Y-m-d');
        $end   = Carbon::create($year, 12, 31)->endOfYear()->format('Y-m-d');

        $holidays = Holiday::inRange($start, $end)
            ->load('creator:id,name');

        // Hitung hari kerja normal (office pattern) dalam tahun yang dipilih,
        // mengacu pada work_type office_5 (Senin-Jumat) dan office_6 (Senin-Sabtu).
        $workingDays = 0;
        $cursor = Carbon::create($year, 1, 1);
        while ($cursor->year === $year) {
            $dow = $cursor->dayOfWeekIso; // 1=Senin ... 7=Minggu
            if ($dow <= 6) {
                $workingDays++;
            }
            $cursor->addDay();
        }

        // Hanya kurangi hari libur yang jatuh pada Senin-Sabtu (bukan Minggu).
        $nonSundayHolidays = $holidays->filter(
            fn (Holiday $h) => $h->date->dayOfWeekIso <= 6
        )->count();
        $workingDays -= $nonSundayHolidays;

        $affectedEmployees = User::query()
            ->whereIn('work_type', ['office_5', 'office_6'])
            ->count();

        return response()->json([
            'year' => $year,
            'total_holidays' => $holidays->count(),
            'total_working_days' => max($workingDays, 0),
            'affected_employees' => $affectedEmployees,
            'holidays' => $holidays->map(fn (Holiday $h) => [
                'id'          => $h->id,
                'date'        => $h->date->format('Y-m-d'),
                'name'        => $h->name,
                'description' => $h->description,
                'created_by'  => optional($h->creator)->name,
            ])->values(),
        ]);
    }

    /**
     * Daftar karyawan yang terpengaruh (office_5 dan office_6) untuk referensi.
     *
     * @return JsonResponse
     */
    public function affectedEmployees(): JsonResponse
    {
        $count = User::query()
            ->whereIn('work_type', ['office_5', 'office_6'])
            ->count();

        return response()->json([
            'affected_employees' => $count,
        ]);
    }
}
