<?php

namespace Modules\Users\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;

use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\Contracts\HasAbilities;
use Laravel\Sanctum\HasApiTokens;
use Modules\Audit\Contracts\Auditable;
use Modules\Billing\Concerns\HasBillingProfiles;
use Modules\Drivers\Concerns\HasDriverApplications;
use Modules\Drivers\Concerns\HasDriverPositions;
use Modules\Drivers\Concerns\HasDriverStatus;
use Modules\Shared\Concerns\HasMorphNameHelper;
use Modules\Shared\Concerns\Timezone\HasTimezone;
use Modules\Shared\Support\Metadata;
use Modules\Trips\Concerns\DrivesTrips;
use Modules\Trips\Concerns\RequestsTrips;
use Modules\Users\database\factories\UserFactory;
use Modules\Users\Transformers\UserTransformer;
use MohammedManssour\FileCast\File;
use MohammedManssour\FileCast\FileCast;
use MohammedManssour\FileCast\UploadedFilesObserver;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property string $timezone
 * @property ?string $google_id
 * @property ?string $bio
 * @property ?File $profile_picture
 * @property \PHPUnit\Metadata\Metadata $metadata
 * @property Collection<int, Role> $roles
 */
#[ObservedBy([UploadedFilesObserver::class])]
class User extends Authenticatable implements Auditable
{
    /**
     * @use HasApiTokens<HasAbilities>
     * @use HasFactory<UserFactory>
     */
    use DrivesTrips,
        HasApiTokens,
        HasBillingProfiles,
        HasDriverApplications,
        HasDriverPositions,
        HasDriverStatus,
        HasFactory,
        HasMorphNameHelper,
        HasRoles,
        HasTimezone,
        Notifiable,
        RequestsTrips;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'timezone',
        'metadata',
        'bio',
        'profile_picture',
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

    /*-----------------------------------------------------
    * Configurations
    -----------------------------------------------------*/
    /**
     * Create a new factory instance for the model.
     *
     * @return TFactory|null
     */
    protected static function newFactory()
    {
        return UserFactory::new();
    }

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
            'metadata' => Metadata::class,
            'profile_picture' => FileCast::class.':profiles,public',
        ];
    }

    /**
     * The user's values in an audit entry: only the roles.
     * Reads the roles from the database, so the values are fresh before and after a change, without touching the loaded relations.
     *
     * @return array{roles: list<string>}
     */
    public function toAuditableArray(): array
    {
        return [
            'roles' => array_values($this->roles()->pluck('name')->sort()->all()),
        ];
    }

    public static function trnasformer(): UserTransformer
    {
        return new UserTransformer;
    }
}
