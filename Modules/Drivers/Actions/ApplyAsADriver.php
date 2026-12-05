<?php

namespace Modules\Drivers\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Drivers\Data\DriverApplicationData;
use Modules\Drivers\Enums\DriverApplicationStatus;
use Modules\Drivers\Exceptions\AlreadyApprovedException;
use Modules\Drivers\Exceptions\LicenceInUseException;
use Modules\Drivers\Exceptions\PendingApplicationExistsException;
use Modules\Drivers\Models\DriverApplication;
use Modules\Users\Models\User;
use Throwable;

/**
 * An applicant applies to become a driver: a new pending application, with the licence image on the licences disk.
 *
 * The checks in code give the clear error first. Two requests at once can both pass them, so the
 * partial unique indexes have the last word, and their violation becomes the same error.
 * A refused application leaves no row and no stored image.
 */
class ApplyAsADriver
{
    use AsFake,
        AsObject;

    public function handle(User $applicant, DriverApplicationData $data): DriverApplication
    {
        $this->ensureApplicantMayApply($applicant);
        $this->ensureLicenceIsFree($data->licence_number);

        $application = new DriverApplication([
            'user_id' => $applicant->id,
            'vehicle_plate' => $data->vehicle_plate,
            'licence_number' => $data->licence_number,
            'licence_expires_at' => $data->licence_expires_at,
            'licence_image' => $data->licence_image,
            'status' => DriverApplicationStatus::Pending,
        ]);

        try {
            $application->save();

            return $application;
        } catch (Throwable $exception) {
            $application->licence_image->delete();

            throw $exception instanceof UniqueConstraintViolationException
                ? $this->conflictFor($exception)
                : $exception;
        }
    }

    /**
     * An applicant with a pending or an approved application cannot apply.
     */
    private function ensureApplicantMayApply(User $applicant): void
    {
        $statuses = $applicant->driverApplications()
            ->whereIn('status', DriverApplicationStatus::active())
            ->pluck('status');

        if ($statuses->contains(DriverApplicationStatus::Pending)) {
            throw new PendingApplicationExistsException;
        }

        if ($statuses->contains(DriverApplicationStatus::Approved)) {
            throw new AlreadyApprovedException;
        }
    }

    /**
     * A licence number belongs to at most one pending or approved application.
     */
    private function ensureLicenceIsFree(string $licenceNumber): void
    {
        $inUse = DriverApplication::query()
            ->where('licence_number', $licenceNumber)
            ->whereIn('status', DriverApplicationStatus::active())
            ->exists();

        if ($inUse) {
            throw new LicenceInUseException;
        }
    }

    /**
     * Maps a unique-index violation to the error its check in code gives, by index name.
     */
    private function conflictFor(UniqueConstraintViolationException $exception): Throwable
    {
        return match (true) {
            str_contains($exception->getMessage(), DriverApplication::PendingUserIndex) => new PendingApplicationExistsException,
            str_contains($exception->getMessage(), DriverApplication::ActiveLicenceIndex) => new LicenceInUseException,
            default => $exception,
        };
    }
}
