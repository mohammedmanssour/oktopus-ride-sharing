<?php

namespace Modules\Drivers\Models;

use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Audit\Contracts\Auditable;
use Modules\Drivers\database\factories\DriverApplicationFactory;
use Modules\Drivers\Enums\DriverApplicationStatus;
use Modules\Drivers\Exceptions\ApplicationNotPendingException;
use Modules\Drivers\Exceptions\OwnApplicationException;
use Modules\Drivers\Transformers\DriverApplicationTransformer;
use Modules\Users\Models\User;
use MohammedManssour\FileCast\File;
use MohammedManssour\FileCast\FileCast;
use MohammedManssour\FileCast\UploadedFilesObserver;

/**
 * A user's request to become a driver. A rejected application stays as it was;
 * applying again makes a new one.
 *
 * @property int $id
 * @property int $user_id
 * @property string $vehicle_plate
 * @property string $licence_number
 * @property Carbon $licence_expires_at
 * @property File $licence_image the image on the private licences disk
 * @property DriverApplicationStatus $status
 * @property ?string $rejection_reason
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 * @property-read User $user
 */
#[ObservedBy([UploadedFilesObserver::class])]
class DriverApplication extends Model implements Auditable
{
    /** @use HasFactory<DriverApplicationFactory> */
    use HasFactory;

    /**
     * The private disk that holds licence images.
     */
    public const string LicenceImageDisk = 'licences';

    public const string PendingUserIndex = 'driver_applications_pending_user_unique';

    public const string ActiveLicenceIndex = 'driver_applications_active_licence_unique';

    /**
     * One approved application per user: the approved application is the driver profile (ADR 0006).
     */
    public const string ApprovedUserIndex = 'driver_applications_approved_user_unique';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'vehicle_plate',
        'licence_number',
        'licence_expires_at',
        'licence_image',
        'status',
        'rejection_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'licence_expires_at' => 'date',
            'status' => DriverApplicationStatus::class,
            'licence_image' => FileCast::class.':,private,'.self::LicenceImageDisk,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Only a pending application of another user can be approved or rejected.
     *
     * @throws ApplicationNotPendingException
     * @throws OwnApplicationException
     */
    public function ensureDecidableBy(User $admin): void
    {
        if ($this->status !== DriverApplicationStatus::Pending) {
            throw new ApplicationNotPendingException;
        }

        if ($this->user_id === $admin->id) {
            throw new OwnApplicationException;
        }
    }

    /**
     * Expired when the licence ended before today (app time zone): a licence is valid through its last day.
     */
    /**
     * Only applications whose licence is valid today (app time zone): the same rule as isLicenceExpired().
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function whereHasValidLicense(Builder $query): void
    {
        $query->where('licence_expires_at', '>=', today()->toDateString());
    }

    public function isLicenceExpired(): bool
    {
        return $this->licence_expires_at->lt(today());
    }

    /**
     * Save the approved status. The approved application is the driver profile.
     */
    public function approve(): void
    {
        $this->status = DriverApplicationStatus::Approved;
        $this->save();
    }

    /**
     * Save the rejected status with the reason the applicant sees.
     */
    public function reject(string $reason): void
    {
        $this->status = DriverApplicationStatus::Rejected;
        $this->rejection_reason = $reason;
        $this->save();
    }

    /**
     * The application's values in an audit entry: its decision, never the licence image path.
     *
     * @return array{status: string, rejection_reason: ?string}
     */
    public function toAuditableArray(): array
    {
        return [
            'status' => $this->status->value,
            'rejection_reason' => $this->rejection_reason,
        ];
    }

    public static function transformer(): DriverApplicationTransformer
    {
        return new DriverApplicationTransformer;
    }

    protected static function newFactory(): DriverApplicationFactory
    {
        return DriverApplicationFactory::new();
    }
}
