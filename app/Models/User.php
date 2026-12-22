<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

/**
 * App system of record for people. Bound to Entra SSO by email only —
 * this table intentionally has no Entra object ID column.
 *
 * @property int $id
 * @property string $first_name
 * @property string $last_name
 * @property string $email
 * @property string $display_name
 * @property string|null $title
 * @property bool $is_disabled
 * @property bool $is_district_manager
 * @property bool $is_district_admin
 * @property bool $is_district_view
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $table = 'dc_user';

    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'display_name',
        'title',
        'is_disabled',
        'is_district_manager',
        'is_district_admin',
        'is_district_view',
    ];

    protected function casts(): array
    {
        return [
            'is_disabled' => 'boolean',
            'is_district_manager' => 'boolean',
            'is_district_admin' => 'boolean',
            'is_district_view' => 'boolean',
        ];
    }

    /**
     * SSO-only accounts have no local password.
     */
    public function getAuthPassword(): string
    {
        return '';
    }

    public function roleAssignments(): HasMany
    {
        return $this->hasMany(UserRoleAssignment::class, 'user_id');
    }

    public function managedSchools(): HasMany
    {
        return $this->hasMany(School::class, 'manager_user_id');
    }

    public function digestSendLogs(): HasMany
    {
        return $this->hasMany(DigestSendLog::class, 'user_id');
    }

    public function emailLogs(): HasMany
    {
        return $this->hasMany(EmailLog::class, 'user_id');
    }

    public function articleReadEvents(): HasMany
    {
        return $this->hasMany(ArticleReadEvent::class, 'user_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_disabled', false);
    }

    /**
     * District Manager, elevated District Admin, and District View may open admin screens.
     */
    public function canViewDistrictAdmin(): bool
    {
        return ! $this->is_disabled
            && ($this->is_district_manager || $this->is_district_admin || $this->is_district_view);
    }

    /**
     * First screen after Entra sign-in when no intended URL is stored.
     * District users land on the admin dashboard, which includes the program overview.
     */
    public function postLoginRouteName(): string
    {
        return $this->canViewDistrictAdmin() ? 'admin.dashboard' : 'home';
    }

    /**
     * District Manager may change day-to-day district admin data.
     */
    public function canEditDistrictAdmin(): bool
    {
        return ! $this->is_disabled && $this->is_district_manager;
    }

    /**
     * Elevated District Admin may assign the District Admin flag on Users.
     */
    public function canAssignDistrictAdmin(): bool
    {
        return ! $this->is_disabled && $this->is_district_admin;
    }

    /**
     * Elevated District Admin may open email and article-read activity logs.
     */
    public function canViewActivityLogs(): bool
    {
        return ! $this->is_disabled && $this->is_district_admin;
    }

    /**
     * Elevated District Admin may send this user's daily digest by hand.
     */
    public function canSendManualUserNotification(): bool
    {
        return $this->canAssignDistrictAdmin();
    }

    /**
     * District Manager, District Admin, and District View see every school on status boards.
     */
    public function seesAllSchools(): bool
    {
        return $this->canViewDistrictAdmin();
    }

    /**
     * School managers are District Manager or District View users.
     */
    public function canBeSchoolManager(): bool
    {
        return ! $this->is_disabled && ($this->is_district_manager || $this->is_district_view);
    }

    public function managesSchools(): bool
    {
        return $this->managedSchools()->exists();
    }

    /**
     * Resolve a signed-in principal by normalized email (OIDC email or email-shaped UPN).
     */
    public static function findActiveByEmail(string $email): ?self
    {
        $normalized = strtolower(trim($email));

        return static::query()
            ->where('email', $normalized)
            ->where('is_disabled', false)
            ->first();
    }

    /**
     * Update the stored directory title when Entra sent a different non-empty value.
     * A missing Entra title leaves the current value in place.
     */
    public function syncTitleFromEntra(?string $title): void
    {
        $this->syncDirectoryProfileFromEntra(['title' => $title]);
    }

    /**
     * Refresh names and title from Entra when a field is present and different.
     * An omitted or empty field leaves the stored value unchanged.
     *
     * @param  array{first_name?: ?string, last_name?: ?string, display_name?: ?string, title?: ?string}  $profile
     */
    public function syncDirectoryProfileFromEntra(array $profile): void
    {
        $changed = false;

        foreach ([
            'first_name' => 50,
            'last_name' => 50,
            'display_name' => 120,
            'title' => 128,
        ] as $field => $max) {
            $incoming = $profile[$field] ?? null;
            if (! is_string($incoming)) {
                continue;
            }

            $normalized = trim($incoming);
            if ($normalized === '') {
                continue;
            }

            $normalized = Str::of($normalized)->substr(0, $max)->toString();
            if ($this->{$field} === $normalized) {
                continue;
            }

            $this->{$field} = $normalized;
            $changed = true;
        }

        if ($changed) {
            $this->save();
        }
    }
}
