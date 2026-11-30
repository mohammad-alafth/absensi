<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Support\Collection;

class PermissionRange
{
    /**
     * Filter izin yang tanggalnya beririsan
     * dengan periode laporan.
     */
    public static function applyOverlapsPeriod(
        $query,
        $startDate,
        $endDate
    ) {
        $start = Carbon::parse($startDate)->toDateString();
        $end = Carbon::parse($endDate)->toDateString();

        return $query
            ->whereDate('tanggal', '<=', $end)
            ->where(function ($q) use ($start) {
                $q->whereDate('tanggal_selesai', '>=', $start)
                    ->orWhere(function ($subQuery) use ($start) {
                        $subQuery
                            ->whereNull('tanggal_selesai')
                            ->whereDate('tanggal', '>=', $start);
                    });
            });
    }

    /**
     * Menghasilkan semua tanggal izin
     * yang masuk dalam periode laporan.
     */

    public static function datesWithin(
        $permission,
        $startDate,
        $endDate
    ): Collection {
        $permissions = $permission instanceof Collection
            ? $permission
            : collect([$permission]);

        $periodStart = Carbon::parse($startDate)->startOfDay();
        $periodEnd = Carbon::parse($endDate)->startOfDay();

        $dates = collect();

        foreach ($permissions as $item) {
            if (!$item || !$item->tanggal) {
                continue;
            }

            $permissionStart = Carbon::parse($item->tanggal)->startOfDay();

            $permissionEnd = $item->tanggal_selesai
                ? Carbon::parse($item->tanggal_selesai)->startOfDay()
                : $permissionStart->copy();

            $start = $permissionStart->greaterThan($periodStart)
                ? $permissionStart->copy()
                : $periodStart->copy();

            $end = $permissionEnd->lessThan($periodEnd)
                ? $permissionEnd->copy()
                : $periodEnd->copy();

            if ($start->greaterThan($end)) {
                continue;
            }

            while ($start->lessThanOrEqualTo($end)) {
                $dates->push($start->toDateString());
                $start->addDay();
            }
        }

        return $dates->unique()->values();
    }
}
