<?php

namespace App\Models;


use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, LogsActivity;
    use HasRoles {
        hasRole as protected spatieHasRole;
        hasPermissionTo as protected spatieHasPermissionTo;
    }

    public const SUPER_ADMIN_ROLE = 'Super Administrator';

    private ?bool $superAdminCache = null;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'phone',
        'department',
        'notes',
        'last_login_at',
        'email_verified_at',
        'firm_id',
        'is_active',
        'portal_invited_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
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
            'is_active' => 'boolean',
            'portal_invited_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function client()
    {
        return $this->hasOne(Client::class);
    }

    public function partner()
    {
        return $this->hasOne(Partner::class);
    }

    public function firm(): BelongsTo
    {
        return $this->belongsTo(Firm::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email', 'phone', 'department'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * Super Administrator is checked against every firm the user holds roles
     * in, not just the firm currently selected. Without this, a Super
     * Administrator who switches to another firm stops being recognised
     * (roles are stored per firm) and loses access.
     */
    public function isSuperAdmin(): bool
    {
        if ($this->superAdminCache !== null) {
            return $this->superAdminCache;
        }

        $tables = config('permission.table_names');
        $roleKey = config('permission.column_names.role_pivot_key') ?? 'role_id';
        $modelKey = config('permission.column_names.model_morph_key') ?? 'model_id';

        return $this->superAdminCache = \Illuminate\Support\Facades\DB::table($tables['model_has_roles'].' as mhr')
            ->join($tables['roles'].' as r', 'r.id', '=', 'mhr.'.$roleKey)
            ->where('mhr.model_type', $this->getMorphClass())
            ->where('mhr.'.$modelKey, $this->getKey())
            ->where('r.name', self::SUPER_ADMIN_ROLE)
            ->exists();
    }

    public function hasRole($roles, ?string $guard = null): bool
    {
        if ($roles === self::SUPER_ADMIN_ROLE) {
            return $this->isSuperAdmin();
        }

        return $this->spatieHasRole($roles, $guard);
    }

    public function hasPermissionTo($permission, $guardName = null): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        try {
            return $this->spatieHasPermissionTo($permission, $guardName);
        } catch (\Spatie\Permission\Exceptions\PermissionDoesNotExist) {
            // An unknown permission name means "not allowed", not a crashed page.
            return false;
        }
    }
}
