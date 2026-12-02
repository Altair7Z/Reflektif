<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

// Hanya field profil & preferensi pengguna; status moderasi dikelola server
#[Fillable([
    'name',
    'username',
    'email',
    'password',
    'avatar',
    'bio',
    'journal_recall_notifications_enabled',
])]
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
            'suspended_until' => 'datetime',
            'journal_recall_notifications_enabled' => 'boolean',
        ];
    }

    // Role & Otorisasi
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    public function hasRole(string $roleName): bool
    {
        $this->loadMissing('roles');

        return $this->roles->contains('name', $roleName);
    }

    // Domain Member
    public function journalEntries(): HasMany
    {
        return $this->hasMany(JournalEntry::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function reflectionGoals(): HasMany
    {
        return $this->hasMany(ReflectionGoal::class);
    }

    public function agendas(): HasMany
    {
        return $this->hasMany(Agenda::class);
    }

    public function googleConnection(): HasOne
    {
        return $this->hasOne(GoogleConnection::class);
    }

    // Laporan & Moderasi
    public function reportsSubmitted(): HasMany
    {
        return $this->hasMany(ContentReport::class, 'reporter_id');
    }

    public function assignedReports(): HasMany
    {
        return $this->hasMany(ContentReport::class, 'assigned_moderator_id');
    }

    public function moderationActionsTaken(): HasMany
    {
        return $this->hasMany(ModerationAction::class, 'actor_user_id');
    }

    public function moderationActionsReceived(): HasMany
    {
        return $this->hasMany(ModerationAction::class, 'target_user_id');
    }
}
