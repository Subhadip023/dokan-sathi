<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    const ROLE_ADMIN = 1;
    const ROLE_EMPLOYEE = 2;

    const SALARY_NONE = 'none';
    const SALARY_MONTHLY = 'monthly';
    const SALARY_DAILY = 'daily';
    const SALARY_TYPES = [self::SALARY_NONE, self::SALARY_MONTHLY, self::SALARY_DAILY];

    const COMMISSION_NONE = 'none';
    const COMMISSION_PROFIT = 'profit'; // % of gross profit on the staff member's sales
    const COMMISSION_SALES = 'sales';   // % of the staff member's sales amount
    const COMMISSION_TYPES = [self::COMMISSION_NONE, self::COMMISSION_PROFIT, self::COMMISSION_SALES];

    const SCOPE_OWN = 'own'; // commission on sales credited to the person
    const SCOPE_ALL = 'all'; // commission on every sale of the shop (owner and partners only)
    const COMMISSION_SCOPES = [self::SCOPE_OWN, self::SCOPE_ALL];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'role',
        'dokan_id',
        'salary_type',
        'salary_amount',
        'commission_type',
        'commission_rate',
        'commission_scope',
        'pay_start_month',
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
            'salary_amount' => 'float',
            'commission_rate' => 'float',
            'password' => 'hashed',
            'role' => 'integer',
        ];
    }

    public function isOwner(): bool
    {
        return (int) ($this->role ?? self::ROLE_ADMIN) === self::ROLE_ADMIN;
    }

    public function isEmployee(): bool
    {
        return (int) $this->role === self::ROLE_EMPLOYEE;
    }

    /** Pay history; empty when the pay has never changed. */
    public function payRates()
    {
        return $this->hasMany(StaffPayRate::class)->orderBy('from_month');
    }

    public function currentDokan()
    {
        if ($this->isOwner()) {
            return $this->dokans()->first() ?? $this->dokan;
        }
        return $this->dokan;
    }

    public function dokan()
    {
        return $this->belongsTo(Dokan::class, 'dokan_id');
    }

    public function dokans()
    {
        return $this->hasMany(Dokan::class, 'owner_id');
    }
}
