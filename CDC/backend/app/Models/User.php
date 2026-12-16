<?php

namespace App\Models;

use App\Mail\PasswordResetLinkMail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use App\Support\FrontendUrl;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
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
        'is_super_admin',
        'staff_role_id',
        'staff_role_enabled',
        'profile_completed_at',
        'staff_departments',
        'is_active',
        'company_id',
        'first_name',
        'middle_name',
        'last_name',
        'designation',
        'mobile',
        'alias',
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
            'is_super_admin' => 'boolean',
            'staff_role_enabled' => 'boolean',
            'profile_completed_at' => 'datetime',
            'staff_departments' => 'array',
            'is_active' => 'boolean',
            'invited_at' => 'datetime',
            'last_invited_at' => 'datetime',
            'invite_count' => 'integer',
            'activated_at' => 'datetime',
            'invite_revoked_at' => 'datetime',
        ];
    }

    /**
     * Invitation status of a student account (S5): `accepted` once a password was set, `revoked` when the CDC
     * cancelled the link before that, otherwise `sent`.
     */
    public function invitationStatus(): string
    {
        if ($this->activated_at !== null) {
            return 'accepted';
        }

        return $this->invite_revoked_at !== null ? 'revoked' : 'sent';
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function studentProfile(): HasOne
    {
        return $this->hasOne(StudentProfile::class);
    }

    /** The signed-in student's profile, with $with loaded; 404 when this account has none. */
    public function studentProfileOrFail(array $with = []): StudentProfile
    {
        abort_if(! $this->studentProfile, 404, 'Student profile not found.');

        return $with ? $this->studentProfile->load($with) : $this->studentProfile;
    }

    public function calendarEntries(): HasMany
    {
        return $this->hasMany(CalendarEntry::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(PortalNotification::class);
    }

    public function emailLogs(): HasMany
    {
        return $this->hasMany(EmailLog::class);
    }

    public function statusChanges(): HasMany
    {
        return $this->hasMany(FormStatusHistory::class, 'changed_by');
    }

    public function sendPasswordResetNotification($token): void
    {
        $frontendUrl = FrontendUrl::base();
        $query = http_build_query([
            'token' => (string) $token,
            'email' => $this->getEmailForPasswordReset(),
        ]);

        // Students get the roll-number flavour of the page so they land on the student login afterwards (D53).
        $path = $this->role === 'student' ? '/auth/student/set-password' : '/auth/reset-password';

        $mailable = new PasswordResetLinkMail(
            name: (string) $this->name,
            resetUrl: "{$frontendUrl}{$path}?{$query}",
        );
        // Upgrade 2.4: through the one mail service (logged); sent at once, never queued or capped.
        app(\App\Services\MailDispatchService::class)->send($this, $mailable, $mailable->envelope()->subject, 'emails.password-reset-link', [
            'source' => 'auth.password_reset', 'immediate' => true,
        ]);
    }

    /** Staff role (admins only); see StaffAccessService. */
    public function staffRole(): BelongsTo
    {
        return $this->belongsTo(StaffRole::class);
    }

    public function permissionOverrides(): HasMany
    {
        return $this->hasMany(UserPermissionOverride::class);
    }
}
