<?php

namespace Modules\Drivers\Transformers;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use League\Fractal\Resource\Primitive;
use League\Fractal\TransformerAbstract;
use Modules\Drivers\Enums\DriverApplicationStatus;
use Modules\Drivers\Models\DriverApplication;

/**
 * The admin's view of an application, with its applicant. It never holds the licence image bytes or its raw path;
 * the `licence_image_url` include gives a signed link to the image instead.
 */
class AdminDriverApplicationTransformer extends TransformerAbstract
{
    /**
     * @var list<string>
     */
    protected array $defaultIncludes = ['applicant'];

    /**
     * @var list<string>
     */
    protected array $availableIncludes = ['licence_image_url'];

    /**
     * @return array{id: int, vehicle_plate: string, licence_number: string, licence_expires_at: string, status: string, rejection_reason?: ?string, created_at: ?Carbon, updated_at: ?Carbon}
     */
    public function transform(DriverApplication $model): array
    {
        return [
            'id' => $model->id,
            'vehicle_plate' => $model->vehicle_plate,
            'licence_number' => $model->licence_number,
            'licence_expires_at' => $model->licence_expires_at->toDateString(),
            'status' => $model->status->value,
            ...($model->status === DriverApplicationStatus::Rejected ? ['rejection_reason' => $model->rejection_reason] : []),
            'created_at' => $model->created_at,
            'updated_at' => $model->updated_at,
        ];
    }

    /**
     * The applicant's id, name and email only.
     */
    public function includeApplicant(DriverApplication $model): Primitive
    {
        return $this->primitive([
            'id' => $model->user->id,
            'name' => $model->user->name,
            'email' => $model->user->email,
        ]);
    }

    /**
     * A signed link to the licence image, valid for 5 minutes, so a leaked link soon stops working.
     */
    public function includeLicenceImageUrl(DriverApplication $model): Primitive
    {
        return $this->primitive(
            Storage::disk(DriverApplication::LicenceImageDisk)
                ->temporaryUrl($model->licence_image->path(), now()->addMinutes(5)),
        );
    }
}
