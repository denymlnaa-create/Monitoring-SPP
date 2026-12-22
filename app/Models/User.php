<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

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
        'role',
    ];

    /**
     * Check whether the user is an Admin (manages users, budget year sheets, and SPP data).
     */
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Check whether the user can create, edit, and delete SPP data (Admin or Editor).
     */
    public function canEdit(): bool
    {
        return in_array($this->role, ['admin', 'editor'], true);
    }

    /**
     * Backward-compatible alias for canEdit().
     */
    public function isEditor(): bool
    {
        return $this->canEdit();
    }

    /**
     * Check whether the user only has Read Only access.
     */
    public function isReadOnly(): bool
    {
        return !$this->canEdit();
    }

    /**
     * Human-readable role label for the UI.
     */
    public function roleLabel(): string
    {
        return match ($this->role) {
            'admin'  => 'Admin',
            'editor' => 'Editor',
            default  => 'Read Only',
        };
    }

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
}
