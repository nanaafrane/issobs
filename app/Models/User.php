<?php

namespace App\Models;


// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use App\Models\Department;
use App\Models\Field;
use App\Support\Access\Access;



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
        'phone_number',
        'ghana_card',
        'gender',
        'department_id',
        'role_id',
        'path',
        'field_id',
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
        ];
    }


    public function field()
    {
        return $this->belongsTo(Field::class);
    }


    public function department()
    {
       return $this->belongsTo(Department::class);

    }

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * New-style check: may this user do "<module>.<action>" (e.g. "receipts.approve_ho")?
     * Role grants plus the user's own exceptions; see App\Support\Access\Access.
     */
    public function canDo(string $permission): bool
    {
        return Access::for($this)->allows($permission);
    }

    /** "office", "group" or "all" for a permission the user has; null if they do not have it. */
    public function accessScope(string $permission): ?string
    {
        return Access::for($this)->scope($permission);
    }

    public function access(): Access
    {
        return Access::for($this);
    }


    /**
     * Does the user's role have one of these keys? $user->roleIs(Role::MANAGER).
     * For what a role IS. For what someone MAY DO, use canDo() (docs/organisation.md).
     */
    public function roleIs(string ...$keys): bool
    {
        return (bool) $this->role?->hasKey(...$keys);
    }

    /** Is the user in one of these departments (by key)? $user->inDepartment(Department::HR). */
    public function inDepartment(string ...$keys): bool
    {
        return (bool) $this->department?->hasKey(...$keys);
    }

    /**
     * Does the user see every office in this module (its view or reports permission is for
     * all offices)? Otherwise lists are cut to their office and its sub-offices.
     */
    public function seesEveryOffice(string $module): bool
    {
        $access = \App\Support\Access\Access::for($this);

        return $access->scope("$module.view") === \App\Support\Access\Access::ALL
            || $access->scope("$module.reports") === \App\Support\Access\Access::ALL;
    }

    /**
     * The offices whose records this user sees in a module, as set on the Access screen
     * ("Offices" on the module's row): null = every office; otherwise a list of office ids.
     * The wider of the module's view and reports scopes decides:
     *   all    → null
     *   group  → their office and its sub-offices (Field::managedIds)
     *   office → their office only
     * With neither permission (not set up yet), their office and its sub-offices, as before
     * the switch-over, so nobody loses their own office's records while grants are filled in.
     *
     * @return list<int>|null
     */
    public function officeIdsFor(string $module): ?array
    {
        $access = \App\Support\Access\Access::for($this);
        $scope = null;
        foreach (["$module.view", "$module.reports"] as $key) {
            $s = $access->scope($key);
            if ($s !== null) {
                $scope = \App\Support\Access\Access::wider($scope, $s);
            }
        }

        return match ($scope) {
            \App\Support\Access\Access::ALL => null,
            \App\Support\Access\Access::OFFICE => $this->field_id ? [(int) $this->field_id] : [],
            default => \App\Support\Offices::idsFor($this),
        };
    }

    /** Users with this role key, optionally only in these departments (by key). */
    public function scopeWithRoleKey($query, string|array $roles, string|array|null $departments = null)
    {
        $query->whereIn('role_id', \App\Models\Role::idsOf(...(array) $roles) ?: [0]);
        if ($departments !== null) {
            $query->whereIn('department_id', \App\Models\Department::idsOf(...(array) $departments) ?: [0]);
        }

        return $query;
    }

    // hasRole() / hasPermission() are gone: what someone may do is canDo('module.action');
    // what a role or department IS is roleIs() / inDepartment() by key. docs/access-control.md


}
