<?php

namespace Modules\Drivers\Tests\Feature\Http\Controllers;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Modules\Drivers\Exceptions\AlreadyApprovedException;
use Modules\Drivers\Exceptions\PendingApplicationExistsException;
use Modules\Drivers\Models\DriverApplication;
use Modules\Users\Tests\Support\HasTestUser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class DriverApplicationsControllerTest extends TestCase
{
    use HasTestUser;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(DriverApplication::LicenceImageDisk);
        Carbon::setTestNow('2027-03-10 10:00:00');
    }

    #[Test]
    public function a_user_applies_and_gets_the_pending_application_without_a_link_to_the_image(): void
    {
        $user = $this->user();

        $response = $this->postJson(route('driver-application.store'), $this->validPayload())
            ->assertCreated();

        $application = DriverApplication::query()->sole();
        $this->assertSame($user->id, $application->user_id);
        $this->assertSame([$application->licence_image->path()], Storage::disk(DriverApplication::LicenceImageDisk)->allFiles());
        $response
            ->assertJsonPath('data.id', $application->id)
            ->assertJsonPath('data.vehicle_plate', 'DXB A 12345')
            ->assertJsonPath('data.licence_number', 'LIC123456')
            ->assertJsonPath('data.licence_expires_at', '2027-06-30')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonMissingPath('data.rejection_reason')
            ->assertJsonMissingPath('data.licence_image');
    }

    #[Test]
    public function an_expired_licence_is_unprocessable_and_leaves_no_row_and_no_image(): void
    {
        $this->user();

        $this->postJson(route('driver-application.store'), $this->validPayload(['licence_expires_at' => '2027-03-09']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['licence_expires_at']);

        $this->assertSame(0, DriverApplication::query()->count());
        $this->assertSame([], Storage::disk(DriverApplication::LicenceImageDisk)->allFiles());
    }

    #[Test]
    public function a_user_with_a_pending_application_gets_a_conflict(): void
    {
        $user = $this->user();
        DriverApplication::factory()->for($user)->create();

        $this->postJson(route('driver-application.store'), $this->validPayload())
            ->assertConflict()
            ->assertJsonPath('message', (new PendingApplicationExistsException)->getMessage());
    }

    #[Test]
    public function a_user_with_an_approved_application_gets_a_conflict(): void
    {
        $user = $this->user();
        DriverApplication::factory()->for($user)->approved()->create();

        $this->postJson(route('driver-application.store'), $this->validPayload())
            ->assertConflict()
            ->assertJsonPath('message', (new AlreadyApprovedException)->getMessage());
    }

    #[Test]
    public function a_licence_number_held_by_another_users_application_gets_a_conflict_with_no_detail(): void
    {
        config(['app.debug' => false]);
        $this->user();
        DriverApplication::factory()->create(['licence_number' => 'LIC123456']);

        $this->postJson(route('driver-application.store'), $this->validPayload())
            ->assertConflict()
            ->assertExactJson(['message' => 'This licence number is already in use.']);
    }

    #[Test]
    public function a_guest_is_unauthorized(): void
    {
        $this->postJson(route('driver-application.store'), $this->validPayload())
            ->assertUnauthorized();

        $this->assertSame(0, DriverApplication::query()->count());
        $this->assertSame([], Storage::disk(DriverApplication::LicenceImageDisk)->allFiles());
    }

    #[Test]
    public function a_user_with_a_pending_application_sees_it(): void
    {
        $user = $this->user();
        $application = DriverApplication::factory()->for($user)->create([
            'vehicle_plate' => 'DXB A 12345',
            'licence_number' => 'LIC123456',
            'licence_expires_at' => '2027-06-30',
        ]);

        $this->getJson(route('driver-application.show'))
            ->assertOk()
            ->assertJsonPath('data.id', $application->id)
            ->assertJsonPath('data.vehicle_plate', 'DXB A 12345')
            ->assertJsonPath('data.licence_number', 'LIC123456')
            ->assertJsonPath('data.licence_expires_at', '2027-06-30')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.created_at', '2027-03-10T10:00:00.000000Z')
            ->assertJsonPath('data.updated_at', '2027-03-10T10:00:00.000000Z');
    }

    #[Test]
    public function a_user_with_a_rejected_application_sees_the_rejection_reason(): void
    {
        $user = $this->user();
        DriverApplication::factory()->for($user)->rejected()->create(['rejection_reason' => 'The licence image is blurred.']);

        $this->getJson(route('driver-application.show'))
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.rejection_reason', 'The licence image is blurred.');
    }

    /**
     * @param  'pending'|'approved'  $status
     */
    #[Test]
    #[TestWith(['pending'])]
    #[TestWith(['approved'])]
    public function the_rejection_reason_is_absent_for_an_application_that_is_not_rejected(string $status): void
    {
        $user = $this->user();
        DriverApplication::factory()->for($user)->create(['status' => $status]);

        $this->getJson(route('driver-application.show'))
            ->assertOk()
            ->assertJsonPath('data.status', $status)
            ->assertJsonMissingPath('data.rejection_reason');
    }

    #[Test]
    public function a_user_with_several_applications_sees_only_the_latest(): void
    {
        $user = $this->user();
        DriverApplication::factory()->for($user)->rejected()->create(['created_at' => '2027-01-01 09:00:00']);
        $latest = DriverApplication::factory()->for($user)->create(['created_at' => '2027-03-01 09:00:00']);
        DriverApplication::factory()->for($user)->rejected()->create(['created_at' => '2027-02-01 09:00:00']);

        $this->getJson(route('driver-application.show'))
            ->assertOk()
            ->assertJsonPath('data.id', $latest->id);
    }

    #[Test]
    public function of_two_applications_made_at_the_same_moment_the_one_made_last_is_the_latest(): void
    {
        $user = $this->user();
        DriverApplication::factory()->for($user)->rejected()->create();
        $latest = DriverApplication::factory()->for($user)->create();

        $this->getJson(route('driver-application.show'))
            ->assertOk()
            ->assertJsonPath('data.id', $latest->id);
    }

    #[Test]
    public function the_view_has_no_link_to_the_licence_image_and_no_image_path(): void
    {
        $user = $this->user();
        $application = DriverApplication::factory()->for($user)->create(['licence_image' => 'licences/abc123.jpg']);

        $response = $this->getJson(route('driver-application.show'))->assertOk();

        $this->assertSame(
            ['id', 'vehicle_plate', 'licence_number', 'licence_expires_at', 'status', 'created_at', 'updated_at'],
            array_keys($response->json('data')),
        );
        $this->assertStringNotContainsString($application->licence_image->path(), $response->getContent());
        $this->assertStringNotContainsString('abc123', $response->getContent());
    }

    #[Test]
    public function a_user_who_never_applied_gets_not_found(): void
    {
        $this->user();

        $this->getJson(route('driver-application.show'))
            ->assertNotFound();
    }

    #[Test]
    public function a_user_never_sees_another_users_application(): void
    {
        DriverApplication::factory()->create();
        $this->user();

        $this->getJson(route('driver-application.show'))
            ->assertNotFound();
    }

    #[Test]
    public function a_guest_is_unauthorized_to_view_an_application(): void
    {
        DriverApplication::factory()->create();

        $this->getJson(route('driver-application.show'))
            ->assertUnauthorized();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validPayload(array $overrides = []): array
    {
        return [
            'vehicle_plate' => 'DXB A 12345',
            'licence_number' => 'LIC123456',
            'licence_expires_at' => '2027-06-30',
            'licence_image' => UploadedFile::fake()->image('licence.jpg'),
            ...$overrides,
        ];
    }
}
