<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Hari libur bersama yang ditetapkan admin untuk karyawan
 * work_type office_5 dan office_6.
 *
 * Tanggal bersifat unik. Integrasi jadwal dilakukan melalui
 * ScheduleService (hanya cabang office_5 / office_6, shift tidak disentuh).
 */
class Holiday extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'date',
        'name',
        'description',
        'created_by',
    ];

    protected $casts = [
        'date' => 'date',
    ];

    /**
     * Admin yang menetapkan hari libur ini.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Apakah tanggal tertentu adalah hari libur admin?
     *
     * @param string|\Carbon\Carbon|Carbon|null $date
     * @return bool
     */
    public static function isAdminHoliday($date): bool
    {
        if ($date === null) {
            return false;
        }

        $formatted = $date instanceof Carbon
            ? $date->format('Y-m-d')
            : Carbon::parse($date)->format('Y-m-d');

        return self::query()
            ->where('date', $formatted)
            ->exists();
    }

    /**
     * Ambil data hari libur admin untuk tanggal tertentu (atau null bila tidak ada).
     *
     * @param string|\Carbon\Carbon|null $date
     */
    public static function findByDate($date): ?self
    {
        if ($date === null) {
            return null;
        }

        $formatted = $date instanceof Carbon
            ? $date->format('Y-m-d')
            : Carbon::parse($date)->format('Y-m-d');

        return self::query()
            ->where('date', $formatted)
            ->first();
    }

    /**
     * Ambil daftar tanggal libur admin dalam rentang (inklusif) sebagai string 'Y-m-d'.
     *
     * @param string|\Carbon\Carbon $start
     * @param string|\Carbon\Carbon $end
     * @return \Illuminate\Support\Collection<int, string>
     */
    public static function datesInRange($start, $end)
    {
        $start = $start instanceof Carbon ? $start->format('Y-m-d') : Carbon::parse($start)->format('Y-m-d');
        $end   = $end instanceof Carbon ? $end->format('Y-m-d') : Carbon::parse($end)->format('Y-m-d');

        return self::query()
            ->whereBetween('date', [$start, $end])
            ->pluck('date')
            ->map(fn ($date) => Carbon::parse($date)->format('Y-m-d'))
            ->unique()
            ->values();
    }

    /**
     * Ambil semua tanggal libur dalam rentang (inklusif).
     *
     * @param string|\Carbon\Carbon $start
     * @param string|\Carbon\Carbon $end
     * @return \Illuminate\Database\Eloquent\Collection<int, static>
     */
    public static function inRange($start, $end)
    {
        $start = $start instanceof Carbon ? $start->format('Y-m-d') : $start;
        $end   = $end instanceof Carbon ? $end->format('Y-m-d') : $end;

        return self::query()
            ->whereBetween('date', [$start, $end])
            ->orderBy('date')
            ->get();
    }
}
