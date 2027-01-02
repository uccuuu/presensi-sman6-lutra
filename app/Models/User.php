<?php

namespace App\Models;

use App\Enums\Role;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use NotificationChannels\WebPush\HasPushSubscriptions;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $username
 * @property string|null $email
 * @property string|null $avatar_path
 * @property-read string|null $avatar
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $initial_password sandi awal (terenkripsi) sampai pengguna menggantinya
 * @property int $device_limit
 * @property bool $is_active
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'username', 'email', 'password'])]
#[Hidden(['password', 'initial_password', 'avatar_path', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPushSubscriptions, HasRoles, Notifiable;

    /** @var list<string> */
    protected $appends = ['avatar'];

    /**
     * URL foto profil (rute terlindungi login) dengan versi agar cache langsung berganti, atau null.
     *
     * @return Attribute<string|null, never>
     */
    protected function avatar(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->avatar_path
            ? route('users.photo', ['user' => $this->id, 'v' => substr(md5($this->avatar_path), 0, 8)], false)
            : null);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'initial_password' => 'encrypted',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Tanpa izin, sakit, atau dinas luar yang disetujui pada tanggal ini.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function notOnLeave(Builder $query, string $date): void
    {
        $query->whereDoesntHave('leaveRequests', fn ($q) => $q->approvedOn($date)->whereIn('type', ['izin', 'sakit', 'dinas_luar']));
    }

    /**
     * Punya status harian di rentang ini; dipakai agar orang yang sudah keluar atau pensiun tetap ikut di rekap lamanya.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function activeDuring(Builder $query, CarbonInterface $from, CarbonInterface $to): void
    {
        $query->whereHas('dailyStatuses', fn ($q) => $q->whereBetween('date', [$from->toDateString(), $to->toDateString()]));
    }

    /**
     * Sekolah hanya punya satu kepala sekolah aktif; akun lama dinonaktifkan dulu sebelum menambah atau mengaktifkan yang baru.
     * shortcut: tanpa kunci baris, dua admin yang menyimpan pada detik yang sama bisa lolos; cukup untuk satu sekolah.
     */
    public static function ensureNoActivePrincipal(?self $except = null): void
    {
        $taken = self::role(Role::KepalaSekolah->value)->where('is_active', true)
            ->when($except, fn ($query) => $query->whereKeyNot($except->id))->exists();
        if ($taken) {
            throw ValidationException::withMessages(['role' => 'Sudah ada akun kepala sekolah yang aktif. Nonaktifkan akun lama terlebih dahulu.']);
        }
    }

    /**
     * Kunci penghitung salah sandi per akun. Perangkat yang sudah terdaftar punya hitungan sendiri, supaya orang iseng
     * yang sengaja salah sandi dari HP lain tidak bisa mengunci pemilik akun.
     */
    public static function lockKey(string $username, bool $ownDevice = false): string
    {
        return 'gagal-masuk:'.$username.($ownDevice ? ':perangkat' : '');
    }

    /** Akun yang terkunci karena salah sandi bisa langsung dipakai lagi. */
    public function unlock(): void
    {
        RateLimiter::clear(self::lockKey($this->username));
        RateLimiter::clear(self::lockKey($this->username, ownDevice: true));
    }

    public function ownsDevice(string $token): bool
    {
        return $token !== '' && $this->devices()->where('token_hash', hash('sha256', $token))->exists();
    }

    /**
     * Putus semua sesi akun ini (kecuali sesi $keep) dan batalkan cookie "ingat saya", mis. setelah sandi
     * diganti atau direset, supaya orang yang sempat mencuri sandi atau sesi ikut keluar. Bila semua sesi diputus,
     * notifikasi ke HP lama (hilang, dijual) ikut berhenti; HP pemilik tersambung lagi saat ia masuk.
     */
    public function endSessions(?string $keep = null): void
    {
        $this->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
        if ($keep === null) {
            $this->pushSubscriptions()->delete();
        }

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
                ->where('user_id', $this->getKey())
                ->when($keep, fn ($query) => $query->where('id', '!=', $keep))
                ->delete();
        }
    }

    /** @return HasMany<Device, $this> */
    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    /** @return HasOne<Teacher, $this> */
    public function teacher(): HasOne
    {
        return $this->hasOne(Teacher::class);
    }

    /** @return HasOne<Staff, $this> */
    public function staff(): HasOne
    {
        return $this->hasOne(Staff::class);
    }

    /** @return HasOne<Student, $this> */
    public function student(): HasOne
    {
        return $this->hasOne(Student::class);
    }

    /** @return HasMany<Activity, $this> kelas kegiatan yang dibina */
    public function coachedActivities(): HasMany
    {
        return $this->hasMany(Activity::class, 'coach_id');
    }

    /** @return HasMany<Attendance, $this> */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /** @return HasMany<DailyStatus, $this> */
    public function dailyStatuses(): HasMany
    {
        return $this->hasMany(DailyStatus::class);
    }

    /** @return HasMany<LeaveRequest, $this> */
    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }
}
