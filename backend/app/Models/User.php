<?php

namespace App\Models;

use App\Enums\Enums\ActivationSource;
use App\Enums\Enums\CoachService;
use App\Enums\RoleName;
use App\Exceptions\UserDeletionNotAllowedException;
use App\Services\Coaching\CoachServiceAccess;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'locale', 'timezone'];

    protected $hidden = ['password', 'remember_token'];

    protected static function booted(): void
    {
        // Accounts own audit and fitness history; they are deactivated, never deleted.
        static::deleting(function (): void {
            throw new UserDeletionNotAllowedException;
        });
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
            'activated_at' => 'datetime',
            'account_deleted_at' => 'datetime',
            'activation_source' => ActivationSource::class,
        ];
    }

    /** Language of mail sent to this account (en or ar). */
    public function preferredLocale(): string
    {
        return in_array($this->locale, ['en', 'ar'], true) ? $this->locale : (string) config('app.locale', 'en');
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles');
    }

    public function coachProfile(): HasOne
    {
        return $this->hasOne(CoachProfile::class);
    }

    public function traineeProfile(): HasOne
    {
        return $this->hasOne(TraineeProfile::class);
    }

    public function coachingRelationships(): HasMany
    {
        return $this->hasMany(CoachTraineeRelationship::class, 'coach_id');
    }

    public function traineeRelationships(): HasMany
    {
        return $this->hasMany(CoachTraineeRelationship::class, 'trainee_id');
    }

    public function bodyMeasurements(): HasMany
    {
        return $this->hasMany(BodyMeasurement::class, 'trainee_id');
    }

    public function workoutAssignments(): HasMany
    {
        return $this->hasMany(WorkoutAssignment::class, 'trainee_id');
    }

    public function workoutSessions(): HasMany
    {
        return $this->hasMany(WorkoutSession::class, 'trainee_id');
    }

    public function cardioSessions(): HasMany
    {
        return $this->hasMany(CardioSession::class, 'trainee_id');
    }

    /** Relationships where this user is the trainee and the coach link is active. */
    public function activeTraineeRelationships(): HasMany
    {
        return $this->hasMany(CoachTraineeRelationship::class, 'trainee_id')
            ->where('status', 'active')
            ->whereNull('ended_at');
    }

    public function activeCoachingRelationships(): HasMany
    {
        return $this->hasMany(CoachTraineeRelationship::class, 'coach_id')
            ->where('status', 'active')
            ->whereNull('ended_at');
    }

    public function hasRole(RoleName|string $role): bool
    {
        $roleName = $role instanceof RoleName ? $role->value : $role;
        $this->loadMissing('roles');

        return $this->roles->contains('name', $roleName);
    }

    public function hasAnyRole(array $roles): bool
    {
        foreach ($roles as $role) {
            if ($this->hasRole($role)) {
                return true;
            }
        }

        return false;
    }

    /** Permanent first-unlock flag (never cleared). Coaches and super admins are exempt from the gate, see ActivationService. */
    public function isActivated(): bool
    {
        return $this->activated_at !== null;
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(RoleName::SUPER_ADMIN);
    }

    public function isCoach(): bool
    {
        return $this->hasRole(RoleName::COACH);
    }

    public function isTrainee(): bool
    {
        return $this->hasRole(RoleName::TRAINEE);
    }

    public function isCoaching(User $trainee): bool
    {
        return $this->activeCoachingRelationships()
            ->where('trainee_id', $trainee->id)
            ->exists();
    }

    /** Roster/identity only: any active relationship. Never use this for data access; use isCoachingFor(). */
    public function isCoachingFor(User $trainee, CoachService $service): bool
    {
        return app(CoachServiceAccess::class)->allows($this, $trainee, $service);
    }

    /** Either service (D-3: measurements and basic profile). */
    public function isCoachingForAnyService(User $trainee): bool
    {
        return app(CoachServiceAccess::class)->allowsAny($this, $trainee);
    }
}
