<?php

namespace App\Models\OAuth;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

/**
 * The school's rules for one app: who may sign in and whether it's switched on.
 * Also the subject of the app's entries in activity_logs.
 */
class ClientSetting extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUSPENDED = 'suspended';

    protected $table = 'oauth_client_settings';

    protected $fillable = [
        'oauth_client_id',
        'description',
        'homepage_url',
        'allowed_roles',
        'role_names',
        'requires_enrollment',
        'skips_consent',
        'shared_computers',
        'status',
        'created_by',
    ];

    protected $casts = [
        'allowed_roles' => 'array',
        'role_names' => 'array',
        'requires_enrollment' => 'boolean',
        'skips_consent' => 'boolean',
        'shared_computers' => 'boolean',
    ];

    /** A name: lowercase letters, digits and underscores, starting with a letter. */
    public const ROLE_NAME_PATTERN = '/^[a-z][a-z0-9_]{0,29}$/';

    /** @var array<string, bool> */
    private static array $columns = [];

    /** Whether the role_names column exists yet (the migration may not have run). */
    public static function supportsRoleNames(): bool
    {
        return self::hasColumn('role_names');
    }

    /** Whether the shared_computers column exists yet (the migration may not have run). */
    public static function supportsSharedComputers(): bool
    {
        return self::hasColumn('shared_computers');
    }

    private static function hasColumn(string $column): bool
    {
        return self::$columns[$column] ??= Schema::hasColumn('oauth_client_settings', $column);
    }

    public static function flushColumnCache(): void
    {
        self::$columns = [];
    }

    /**
     * What this app calls a SIS role (the `app_role` it receives): MIS's name
     * for it, or the role itself.
     */
    public function appRoleFor(?string $role): ?string
    {
        if ($role === null) {
            return null;
        }

        return ($this->role_names ?? [])[$role] ?? $role;
    }

    /**
     * Keeps only names for allowed roles that differ from the role, so the
     * stored map stays short. Null when nothing is renamed.
     *
     * @param  array<string, ?string>|null  $names
     * @param  string[]  $allowedRoles
     * @return array<string, string>|null
     */
    public static function cleanRoleNames(?array $names, array $allowedRoles): ?array
    {
        $clean = collect($names ?? [])
            ->only($allowedRoles)
            ->map(fn ($name) => is_string($name) ? trim($name) : '')
            ->filter(fn (string $name, string $role) => $name !== '' && $name !== $role)
            ->sortKeys()
            ->all();

        return $clean === [] ? null : $clean;
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'oauth_client_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }
}
