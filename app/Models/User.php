<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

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
        'is_district_admin',
        'is_district_view',
    ];

    protected function casts(): array
    {
        return [
            'is_disabled' => 'boolean',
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

    public function notificationLogs(): HasMany
    {
        return $this->hasMany(NotificationLog::class, 'user_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_disabled', false);
    }

    /**
     * District Admin and District View may open district admin screens.
     */
    public function canViewDistrictAdmin(): bool
    {
        return ! $this->is_disabled && ($this->is_district_admin || $this->is_district_view);
    }

    /**
     * Only District Admin may change district admin data.
     */
    public function canEditDistrictAdmin(): bool
    {
        return ! $this->is_disabled && $this->is_district_admin;
    }

    /**
     * District Admin and District View see every school on status boards.
     */
    public function seesAllSchools(): bool
    {
        return $this->canViewDistrictAdmin();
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
        if ($title === null) {
            return;
        }

        $normalized = trim($title);
        if ($normalized === '') {
            return;
        }

        if ($this->title === $normalized) {
            return;
        }

        $this->title = $normalized;
        $this->save();
    }
}
