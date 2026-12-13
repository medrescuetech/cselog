<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'username', 'email', 'password', 'role', 'active', 'must_change_password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'active' => 'bool',
            'must_change_password' => 'bool',
        ];
    }

    /**
     * Three access tiers. A higher tier includes every right of the tiers below it.
     * user: board, map, log work, logbook, reports.
     * supervisor: user rights plus settings (work types, tags, locations, map overlays,
     * appearance, map refresh) and the diagnostics log.
     * admin: supervisor rights plus user accounts, account roles and clearing the log.
     */
    public const ROLES = ['user' => 0, 'supervisor' => 1, 'admin' => 2];

    public function atLeast(string $role): bool
    {
        return (self::ROLES[$this->role] ?? -1) >= (self::ROLES[$role] ?? 99);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }
}
