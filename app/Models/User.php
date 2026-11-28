<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use App\Models\Leave;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'face_descriptor',
        'face_embedding',
        'face_status',
        'face_enrolled_at',
        'face_samples',
        'face_threshold',
        'finger_id',
        'leave_quota',
        'is_approved',
        'password_reset_request',
        'work_type',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'face_embedding',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            // Vektor wajah disimpan terenkripsi (AES-256-CBC, kunci APP_KEY Laravel).
            // Dipakai cast bawaan agar ringan tanpa infrastruktur tambahan, dan
            // tidak perlu dienkripsi ulang saat dibaca.
            'face_embedding' => 'encrypted',
        ];
    }

    public function leaves()
    {
        return $this->hasMany(Leave::class);
    }

    /**
     * Perangkat yang terikat ke akun (device binding).
     *
     * Hanya untuk pencatatan & tampilan; tidak dipakai sebagai gerbang absen.
     */
    public function devices(): HasMany
    {
        return $this->hasMany(UserDevice::class);
    }

    public function employeeShifts()
    {
        return $this->hasMany(EmployeeShift::class);
    }

    public function shiftChangeRequests()
    {
        return $this->hasMany(ShiftChangeRequest::class);
    }

    public function getRoleLabelAttribute()
    {
        $roles = [
            'admin' => 'ADMIN',
            'hrd' => 'HRD',
            'it' => 'IT',
            'marketing' => 'MARKETING',
            'creator' => 'KONTEN CREATOR',
            'head_pegawai' => 'KEPALA BAGIAN UMUM DAN KEPEGAWAIAN',
            'director' => 'DIREKTUR',
            
            'sekretariat' => 'SEKRETARIAT',
            'supervisor' => 'SUPERVISOR',
            'spv' => 'SUPERVISOR',

            // Divisi & stage approval (struktur baru)
            'medical_service' => 'MEDICAL SERVICE',
            // 'ugd' => 'UGD',
            // 'pj_ugd' => 'PENANGGUNG JAWAB UGD',
            // 'ranap' => 'RAWAT INAP',
            // 'pj_ranap' => 'PENANGGUNG JAWAB RAWAT INAP',
            'ok' => 'KAMAR OPERASI',
            'pj_ok' => 'PENANGGUNG JAWAB KAMAR OPERASI',
            'pj_pipp' => 'PENANGGUNG JAWAB PIPP',
            'rm' => 'REKAM MEDIS',
            'pj_rm' => 'PENANGGUNG JAWAB REKAM MEDIS',
            'gizi' => 'GIZI',
            'pj_gizi' => 'PENANGGUNG JAWAB GIZI',
            'admission' => 'ADMISSION',
            'pj_admission' => 'PENANGGUNG JAWAB ADMISSION',
            'accounting' => 'ACCOUNTING',
            'pj_accounting' => 'PENANGGUNG JAWAB ACCOUNTING',
            'pj_it' => 'PENANGGUNG JAWAB IT',
            'kabag_umum' => 'KABAG UMUM',
            'manager_umum' => 'MANAGER UMUM',
            'kabag_marketing' => 'KABAG MARKETING',
            'kabag_nurse' => 'KABAG PERAWAT',
            'manager_finance' => 'MANAGER KEUANGAN',
            'pipp' => 'PIPP',
            'it' => 'IT',
            'pj_security' => 'PENANGGUNG JAWAB SECURITY',
            'pj_marketing' => 'PENANGGUNG JAWAB MARKETING',
            'pj_ipsrs' => 'PENANGGUNG JAWAB IPSRS',
            'pj_casemix' => 'PENANGGUNG JAWAB CASEMIX',
            'pj_nurse' => 'PENANGGUNG JAWAB PERAWAT',
            'nurse_ok' => 'PERAWAT OK',
            'nurse' => 'PERAWAT',
            'finance' => 'KEUANGAN',
            'security' => 'SECURITY',
            'ro' => 'REFRAKSIONIS OPTISIEN',
            'pj_ro' => 'PENANGGUNG JAWAB REFRAKSIONIS OPTISIEN',
            'pj_pharmacist' => 'PENANGGUNG JAWAB APOTEKER',
            'pharmacist' => 'APOTEKER',
            'pj_finance' => 'PENANGGUNG JAWAB KEUANGAN',
            'pj_cs' => 'PENANGGUNG JAWAB CLEANING SERVICE',
            'cs' => 'CLEANING SERVICE',
            'pj_administrasi' => 'PENANGGUNG JAWAB ADMINISTRASI',
            'administrasi' => 'ADMINISTRASI',
            'nutrition' => 'GIZI',
            'medical_record' => 'REKAM MEDIS',
            'casemix' => 'CASEMIX',
            'ipsrs' => 'IPSRS',
        ];

        return $roles[$this->role]
            ?? strtoupper(str_replace('_', ' ', $this->role));
    }

    public function shifts()
    {
        return $this->hasMany(\App\Models\EmployeeShift::class, 'user_id');
    }

    public function getUsedLeaveAttribute()
    {
        $leaves = $this->leaves()
            ->where('status', 'approved')
            ->get(['id', 'leave_type', 'total_days']);

        return (int) $leaves->filter(function ($leave) {
            return !\App\Models\Leave::isQuotaExempt($leave->leave_type);
        })->sum('total_days');
    }

    public function getRemainingLeaveAttribute()
    {
        return max(
            $this->leave_quota - $this->used_leave,
            0
        );
    }
}
