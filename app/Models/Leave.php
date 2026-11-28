<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\User;
use App\Models\Concerns\CompressesSignatureAttributes;

class Leave extends Model
{
    use CompressesSignatureAttributes;

    protected $table = 'leaves';

    public const NON_QUOTA_TYPES = [
        'Cuti Nikah',
        'Menikah',
        'Cuti Melahirkan',
        'Melahirkan',
        'Cuti Pernikahan Anak',
        'Pernikahan Anak',
        'Khitanan / Baptis',
        'Khitanan/Baptis',
        'Khitanan/bhaptis',
        'Istri Sah Melahirkan / Keguguran',
        'Istri Melahirkan / Keguguran',
        'Kematian Anggota Keluarga',
    ];

    /**
     * Cek apakah jenis cuti bebas kuota (tidak memotong kuota cuti tahunan).
     */
    public static function isQuotaExempt(?string $type): bool
    {
        if (!$type) {
            return false;
        }

        $needle = strtolower(str_replace([' ', '/', '-', '_'], '', $type));

        $exemptNormalized = [
            'cutinikah',
            'menikah',
            'cutimelahirkan',
            'melahirkan',
            'cutihamil',
            'cutipernikahananak',
            'pernikahananak',
            'khitananbaptis',
            'khitananbhaptis',
            'istrisahmelahirkankeguguran',
            'istrimelahirkankeguguran',
            'istrisahmelahirkan',
            'istrimelahirkan',
            'kematiananggotakeluarga',
        ];

        foreach ($exemptNormalized as $exempt) {
            if ($needle === $exempt || str_contains($needle, $exempt)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Cek apakah jenis cuti adalah Cuti Melahirkan / Cuti Hamil.
     */
    public static function isMaternityLeave(?string $type): bool
    {
        if (!$type) {
            return false;
        }

        $needle = strtolower($type);
        return str_contains($needle, 'melahirkan') || str_contains($needle, 'hamil');
    }

    /**
     * Cek apakah jenis cuti memiliki durasi hari tetap (nikah, pernikahan anak, khitan/baptis, istri melahirkan, kematian).
     */
    public static function isFixedDurationSpecialLeave(?string $type): bool
    {
        return self::fixedDurationDays($type) > 0;
    }

    /**
     * Mendapatkan durasi hari resmi untuk cuti khusus tetap.
     */
    public static function fixedDurationDays(?string $type): int
    {
        if (!$type) {
            return 0;
        }

        $needle = strtolower(str_replace([' ', '/', '-', '_'], '', $type));

        // Cuti Pernikahan Anak: 2 hari
        if (str_contains($needle, 'pernikahananak')) {
            return 2;
        }

        // Cuti Nikah / Menikah karyawan: 3 hari
        if (str_contains($needle, 'nikah') || str_contains($needle, 'menikah')) {
            return 3;
        }

        // Khitanan / Baptis: 2 hari
        if (str_contains($needle, 'khitan') || str_contains($needle, 'baptis') || str_contains($needle, 'bhaptis')) {
            return 2;
        }

        // Istri Melahirkan / Keguguran: 2 hari
        if (str_contains($needle, 'istri')) {
            return 2;
        }

        // Kematian Anggota Keluarga: 2 hari
        if (str_contains($needle, 'kematian')) {
            return 2;
        }

        return 0;
    }

    protected $fillable = [

        'user_id',
        'recipient',

        'start_date',
        'end_date',
        'return_date',

        'total_days',

        'leave_type',
        'reason',

        'delegate_name',
        'delegate_nik',

        'emergency_contact',
        'employee_signature',
        'pdf_file',
        'pj_signature',
        'hrd_signature',

        /*
        |--------------------------------------------------------------------------
        | GLOBAL STATUS
        |--------------------------------------------------------------------------
        */
        'status',
        'approval_workflow_version_id',
        'approval_workflow_snapshot',
        'approval_workflow_snapshot_hash',

        /*
        |--------------------------------------------------------------------------
        | PJ
        |--------------------------------------------------------------------------
        */
        'pj_status',
        'pj_note',
        'pj_approved_by',
        'pj_approved_at',

        /*
        |--------------------------------------------------------------------------
        | HRD
        |--------------------------------------------------------------------------
        */
        'hrd_status',
        'hrd_note',
        'hrd_approved_by',
        'hrd_approved_at',
        // Tambahkan kolom baru di bawah ini:
        'head_status',
        'director_status',
        'head_note',
        'director_note',
        'head_signature',
        'director_signature',
        'head_approved_by',
        'director_approved_by',
        'head_approved_at',
        'director_approved_at',

        /*
        |--------------------------------------------------------------------------
        | APPROVAL STAGE (approver tingkat atas)
        |--------------------------------------------------------------------------
        | Konvensi: nama stage == nama role approver == prefix kolom.
        */
        'medical_service_status',
        'medical_service_signature',
        'medical_service_note',
        'medical_service_approved_by',
        'medical_service_approved_at',

        'kabag_umum_status',
        'kabag_umum_signature',
        'kabag_umum_note',
        'kabag_umum_approved_by',
        'kabag_umum_approved_at',

        'manager_umum_status',
        'manager_umum_signature',
        'manager_umum_note',
        'manager_umum_approved_by',
        'manager_umum_approved_at',

        'kabag_marketing_status',
        'kabag_marketing_signature',
        'kabag_marketing_note',
        'kabag_marketing_approved_by',
        'kabag_marketing_approved_at',

        'manager_finance_status',
        'manager_finance_signature',
        'manager_finance_note',
        'manager_finance_approved_by',
        'manager_finance_approved_at',
    ];

    /*
    |--------------------------------------------------------------------------
    | USER
    |--------------------------------------------------------------------------
    */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /*
    |--------------------------------------------------------------------------
    | PJ APPROVER
    |--------------------------------------------------------------------------
    */
    public function pjApprover()
    {
        return $this->belongsTo(
            User::class,
            'pj_approved_by'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | HRD APPROVER
    |--------------------------------------------------------------------------
    */
    public function hrdApprover()
    {
        return $this->belongsTo(
            User::class,
            'hrd_approved_by'
        );
    }
    public function directorApprover()
    {
        return $this->belongsTo(User::class, 'director_approved_by');
    }
    public function headApprover()
    {
        return $this->belongsTo(User::class, 'head_approved_by');
    }
    public function medicalServiceApprover()
    {
        return $this->belongsTo(User::class, 'medical_service_approved_by');
    }

    public function kabagUmumApprover()
    {
        return $this->belongsTo(User::class, 'kabag_umum_approved_by');
    }

    public function managerUmumApprover()
    {
        return $this->belongsTo(User::class, 'manager_umum_approved_by');
    }

    public function kabagMarketingApprover()
    {
        return $this->belongsTo(User::class, 'kabag_marketing_approved_by');
    }

    public function managerFinanceApprover()
    {
        return $this->belongsTo(User::class, 'manager_finance_approved_by');
    }
}
