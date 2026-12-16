<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'first_name',
        'middle_name',
        'last_name',
        'suffix',
        'email',
        'password',
        'role_id',
        'branch_id',
    ];

    protected static function booted(): void
    {
        static::creating(function (User $user) {
            if (
                is_null($user->branch_id) &&
                (int) ($user->role_id ?? 0) !== 3 &&
                \Illuminate\Support\Facades\Schema::hasTable('branches') &&
                \Illuminate\Support\Facades\Schema::hasColumn('users', 'branch_id')
            ) {
                $user->branch_id = Branch::defaultBranchId();
            }
        });
    }

    /**
     * The accessors to append to the model's array form.
     *
     * @var array<int, string>
     */
    protected $appends = [
        'name',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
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
        ];
    }

    /**
     * Backward-compatible name attribute accessor and mutator.
     */
    protected function name(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::make(
            get: fn () => trim(implode(' ', array_filter([
                $this->first_name,
                $this->middle_name,
                $this->last_name,
                $this->suffix,
            ]))),
            set: function (?string $value) {
                if (empty($value)) {
                    return [
                        'first_name' => '',
                        'middle_name' => null,
                        'last_name' => '',
                        'suffix' => null,
                    ];
                }
                $suffixes = ['Jr.', 'Jr', 'Sr.', 'Sr', 'II', 'III', 'IV', 'V'];
                $parts = array_values(array_filter(explode(' ', trim($value))));
                $suffix = null;
                if (count($parts) > 1 && in_array(end($parts), $suffixes, true)) {
                    $suffix = array_pop($parts);
                }
                if (count($parts) === 1) {
                    return [
                        'first_name' => $parts[0],
                        'middle_name' => null,
                        'last_name' => '',
                        'suffix' => $suffix,
                    ];
                }
                if (count($parts) === 2) {
                    return [
                        'first_name' => $parts[0],
                        'middle_name' => null,
                        'last_name' => $parts[1],
                        'suffix' => $suffix,
                    ];
                }
                $lastName = array_pop($parts);
                $firstName = array_shift($parts);
                $middleName = implode(' ', $parts);
                return [
                    'first_name' => $firstName,
                    'middle_name' => $middleName ?: null,
                    'last_name' => $lastName,
                    'suffix' => $suffix,
                ];
            }
        );
    }

    /**
     * Check if user is an Owner (Role Level 3).
     */
    public function isOwner(): bool
    {
        return (int)$this->role_id === 3 || $this->role?->role_name === 'Level 3';
    }

    /**
     * Check if user is a Manager or Owner (Role Level 2 or 3).
     */
    public function isManagerOrOwner(): bool
    {
        return in_array((int)$this->role_id, [2, 3]) || in_array($this->role?->role_name, ['Level 2', 'Level 3']);
    }

    /**
     * Check if user is a Cashier (Role Level 1).
     */
    public function isCashier(): bool
    {
        return (int)$this->role_id === 1 || $this->role?->role_name === 'Level 1';
    }

    /**
     * Get the role associated with the user.
     */
    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * Get the home branch assigned to the staff member.
     */
    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Human-readable branch assignment label for staff tables and profile cards.
     */
    public function getAssignedBranchLabelAttribute(): string
    {
        if ($this->isOwner() && is_null($this->branch_id)) {
            return 'All Branches (Owner)';
        }

        return $this->branch?->name ?? 'Liberty Branch';
    }

    /**
     * Get orders processed by this user.
     */
    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Get orders voided by this user.
     */
    public function voidedOrders()
    {
        return $this->hasMany(Order::class, 'voided_by');
    }

    public function scopeSearch($query, $search)
    {
        if (!$search) {
            return $query;
        }

        $like = \Illuminate\Support\Facades\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
        
        $driver = \Illuminate\Support\Facades\DB::connection()->getDriverName();
        $fullName = ($driver === 'sqlite' || $driver === 'pgsql') 
            ? "first_name || ' ' || last_name" 
            : "CONCAT(first_name, ' ', last_name)";

        return $query->where(function ($q) use ($search, $like, $fullName) {
            $q->where('first_name', $like, "%{$search}%")
              ->orWhere('last_name', $like, "%{$search}%")
              ->orWhere('email', $like, "%{$search}%")
              ->orWhereRaw("{$fullName} {$like} ?", ["%{$search}%"]);
        });
    }
}