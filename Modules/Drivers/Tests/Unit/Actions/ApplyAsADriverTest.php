<?php

namespace Modules\Drivers\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Drivers\Actions\ApplyAsADriver;
use Modules\Drivers\Data\DriverApplicationData;
use Modules\Drivers\Enums\DriverApplicationStatus;
use Modules\Drivers\Exceptions\AlreadyApprovedException;
use Modules\Drivers\Exceptions\LicenceInUseException;
use Modules\Drivers\Exceptions\PendingApplicationExistsException;
use Modules\Drivers\Models\DriverApplication;
use Modules\Users\Actions\GrantRole;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;
use Throwable;

class ApplyAsADriverTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(DriverApplication::LicenceImageDisk);
        Carbon::setTestNow('2027-03-10 10:00:00');
    }

    #[Test]
    public function it_creates_one_pending_application_with_the_image_on_the_licences_disk(): void
    {
        $applicant = User::factory()->create();

        $application = ApplyAsADriver::make()->handle($applicant, $this->applicationData());

        $this->assertModelIs($application, DriverApplication::query()->sole());
        $application->refresh();
        $this->assertSame($applicant->id, $application->user_id);
        $this->assertSame(DriverApplicationStatus::Pending, $application->status);
        $this->assertSame('DXB A 12345', $application->vehicle_plate);
        $this->assertSame('LIC123456', $application->licence_number);
        $this->assertSame('2027-06-30', $application->licence_expires_at->toDateString());
        $this->assertNull($application->rejection_reason);
        $this->assertSame([$application->licence_image->path()], Storage::disk(DriverApplication::LicenceImageDisk)->allFiles());
    }

    #[Test]
    public function it_stores_the_licence_number_trimmed_upper_case_without_spaces_and_the_plate_trimmed_and_upper_case(): void
    {
        $application = ApplyAsADriver::make()->handle(User::factory()->create(), $this->applicationData([
            'vehicle_plate' => '  dxb a 12345 ',
            'licence_number' => ' ab 12 3 ',
        ]));

        $application->refresh();
        $this->assertSame('DXB A 12345', $application->vehicle_plate);
        $this->assertSame('AB123', $application->licence_number);
    }

    #[Test]
    public function an_applicant_holding_other_roles_may_apply(): void
    {
        $applicant = User::factory()->create();
        GrantRole::make()->handle($applicant, Role::Admin);

        ApplyAsADriver::make()->handle($applicant, $this->applicationData());

        $this->assertSame(1, $applicant->driverApplications()->count());
    }

    #[Test]
    public function an_applicant_with_a_pending_application_is_refused_and_leaves_no_image(): void
    {
        $applicant = User::factory()->create();
        $pending = DriverApplication::factory()->for($applicant)->create();

        $this->assertRefused(PendingApplicationExistsException::class, fn () => ApplyAsADriver::make()->handle($applicant, $this->applicationData()));

        $this->assertModelIs($pending, DriverApplication::query()->sole());
    }

    #[Test]
    public function an_applicant_with_an_approved_application_is_refused_and_leaves_no_image(): void
    {
        $applicant = User::factory()->create();
        $approved = DriverApplication::factory()->for($applicant)->approved()->create();

        $this->assertRefused(AlreadyApprovedException::class, fn () => ApplyAsADriver::make()->handle($applicant, $this->applicationData()));

        $this->assertModelIs($approved, DriverApplication::query()->sole());
    }

    /**
     * @param  'pending'|'approved'  $status
     */
    #[Test]
    #[TestWith(['pending'])]
    #[TestWith(['approved'])]
    public function a_licence_number_held_by_another_users_application_is_refused_after_normalising(string $status): void
    {
        DriverApplication::factory()->create(['licence_number' => 'AB123', 'status' => $status]);

        $this->assertRefused(
            LicenceInUseException::class,
            fn () => ApplyAsADriver::make()->handle(User::factory()->create(), $this->applicationData(['licence_number' => 'ab 123'])),
        );

        $this->assertSame(1, DriverApplication::query()->count());
    }

    #[Test]
    public function a_licence_number_held_only_by_a_rejected_application_is_free(): void
    {
        DriverApplication::factory()->rejected()->create(['licence_number' => 'AB123']);

        $application = ApplyAsADriver::make()->handle(User::factory()->create(), $this->applicationData(['licence_number' => 'AB123']));

        $this->assertSame(DriverApplicationStatus::Pending, $application->status);
        $this->assertSame(2, DriverApplication::query()->where('licence_number', 'AB123')->count());
    }

    #[Test]
    public function a_plate_used_by_another_user_is_accepted(): void
    {
        DriverApplication::factory()->approved()->create(['vehicle_plate' => 'DXB A 12345']);

        $application = ApplyAsADriver::make()->handle(User::factory()->create(), $this->applicationData(['vehicle_plate' => 'DXB A 12345']));

        $this->assertSame('DXB A 12345', $application->refresh()->vehicle_plate);
    }

    #[Test]
    public function an_applicant_whose_application_was_rejected_applies_again_and_the_rejected_row_is_unchanged(): void
    {
        $applicant = User::factory()->create();
        $rejected = DriverApplication::factory()->for($applicant)->rejected()->create(['licence_number' => 'LIC123456']);
        $before = $rejected->fresh()->getAttributes();

        ApplyAsADriver::make()->handle($applicant, $this->applicationData());

        $this->assertSame($before, $rejected->fresh()->getAttributes());
        $this->assertSame(2, $applicant->driverApplications()->count());
        $this->assertSame(1, $applicant->driverApplications()->where('status', DriverApplicationStatus::Pending)->count());
    }

    #[Test]
    public function when_a_pending_application_of_the_same_applicant_appears_after_the_check_the_index_gives_the_same_refusal(): void
    {
        $applicant = User::factory()->create();
        $this->insertAfterTheCheck(['user_id' => $applicant->id, 'licence_number' => 'OTHER999']);

        $this->assertRefused(PendingApplicationExistsException::class, fn () => ApplyAsADriver::make()->handle($applicant, $this->applicationData()));

        $this->rollBackToTheRaceSavepoint();
        $pending = DriverApplication::query()->where('status', DriverApplicationStatus::Pending)->sole();
        $this->assertSame('OTHER999', $pending->licence_number);
    }

    /**
     * @param  'pending'|'approved'  $status
     */
    #[Test]
    #[TestWith(['pending'])]
    #[TestWith(['approved'])]
    public function when_another_users_application_takes_the_licence_after_the_check_the_index_gives_the_same_refusal(string $status): void
    {
        $this->insertAfterTheCheck(['user_id' => User::factory()->create()->id, 'licence_number' => 'LIC123456', 'status' => $status]);

        $this->assertRefused(LicenceInUseException::class, fn () => ApplyAsADriver::make()->handle(User::factory()->create(), $this->applicationData()));

        $this->rollBackToTheRaceSavepoint();
        $this->assertSame(1, DriverApplication::query()->where('licence_number', 'LIC123456')->count());
    }

    #[Test]
    public function any_other_insert_failure_is_rethrown_and_leaves_no_image(): void
    {
        DriverApplication::creating(fn () => throw new RuntimeException('insert failed'));

        $this->assertRefused(RuntimeException::class, fn () => ApplyAsADriver::make()->handle(User::factory()->create(), $this->applicationData()));

        $this->assertSame(0, DriverApplication::query()->count());
    }

    /**
     * Runs the apply, expects the given exception, and checks no licence image is left behind.
     *
     * @param  class-string<Throwable>  $exception
     * @param  callable(): mixed  $apply
     */
    private function assertRefused(string $exception, callable $apply): void
    {
        $thrown = null;

        try {
            $apply();
        } catch (Throwable $caught) {
            $thrown = $caught;
        }

        $this->assertInstanceOf($exception, $thrown);

        $this->assertSame([], Storage::disk(DriverApplication::LicenceImageDisk)->allFiles());
    }

    /**
     * Makes the check in code miss: when the action inserts its application, after the
     * checks ran, a competing row is inserted first, as a parallel request would.
     *
     * Then it opens a savepoint, because a failed statement aborts the Postgres transaction
     * RefreshDatabase wraps the test in. rollBackToTheRaceSavepoint() rolls back to it after
     * the action, so the competing row stays and the test can query again.
     *
     * @param  array<string, mixed>  $competitor
     */
    private function insertAfterTheCheck(array $competitor): void
    {
        $row = DriverApplication::factory()->make($competitor)->getAttributes();
        $inserted = false;

        DriverApplication::creating(function () use ($row, &$inserted): void {
            if ($inserted) {
                return;
            }

            $inserted = true;
            DB::table('driver_applications')->insert([...$row, 'created_at' => now(), 'updated_at' => now()]);
            DB::beginTransaction();
        });
    }

    private function rollBackToTheRaceSavepoint(): void
    {
        DB::rollBack();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function applicationData(array $overrides = []): DriverApplicationData
    {
        return DriverApplicationData::fromArray([
            'vehicle_plate' => 'DXB A 12345',
            'licence_number' => 'LIC123456',
            'licence_expires_at' => '2027-06-30',
            'licence_image' => UploadedFile::fake()->image('licence.jpg'),
            ...$overrides,
        ]);
    }
}
