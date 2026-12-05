<?php

namespace Modules\Drivers\Tests\Feature\Http\Controllers\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Modules\Drivers\Models\DriverApplication;
use Modules\Users\Actions\GrantRole;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DriverApplicationsControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(DriverApplication::LicenceImageDisk);
        Carbon::setTestNow('2027-03-10 10:00:00');
    }

    #[Test]
    public function an_admin_lists_pending_applications_only_oldest_first(): void
    {
        $newer = DriverApplication::factory()->create(['created_at' => '2027-03-09 10:00:00']);
        $older = DriverApplication::factory()->create(['created_at' => '2027-03-08 10:00:00']);
        $sameMomentAsNewer = DriverApplication::factory()->create(['created_at' => '2027-03-09 10:00:00']);
        DriverApplication::factory()->approved()->create(['created_at' => '2027-03-01 10:00:00']);
        DriverApplication::factory()->rejected()->create(['created_at' => '2027-03-01 10:00:00']);

        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->getJson(route('admin.driver-applications.index'))
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.id', $older->id)
            ->assertJsonPath('data.1.id', $newer->id)
            ->assertJsonPath('data.2.id', $sameMomentAsNewer->id);
    }

    #[Test]
    public function each_listed_application_shows_its_fields_and_the_applicants_id_name_and_email(): void
    {
        $applicant = User::factory()->create(['name' => 'Sara Ali', 'email' => 'sara@example.com']);
        $application = DriverApplication::factory()->for($applicant)->create([
            'vehicle_plate' => 'DXB A 12345',
            'licence_number' => 'LIC123456',
            'licence_expires_at' => '2027-06-30',
        ]);

        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->getJson(route('admin.driver-applications.index'))
            ->assertOk()
            ->assertJsonPath('data.0.id', $application->id)
            ->assertJsonPath('data.0.vehicle_plate', 'DXB A 12345')
            ->assertJsonPath('data.0.licence_number', 'LIC123456')
            ->assertJsonPath('data.0.licence_expires_at', '2027-06-30')
            ->assertJsonPath('data.0.status', 'pending')
            ->assertJsonPath('data.0.created_at', '2027-03-10T10:00:00.000000Z')
            ->assertJsonPath('data.0.updated_at', '2027-03-10T10:00:00.000000Z')
            ->assertJsonPath('data.0.applicant', [
                'id' => $applicant->id,
                'name' => 'Sara Ali',
                'email' => 'sara@example.com',
            ])
            ->assertJsonMissingPath('data.0.rejection_reason');
    }

    #[Test]
    public function the_list_has_no_licence_image_link_and_no_image_path(): void
    {
        $application = DriverApplication::factory()->create();

        $response = $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->getJson(route('admin.driver-applications.index'))
            ->assertOk()
            ->assertJsonMissingPath('data.0.licence_image')
            ->assertJsonMissingPath('data.0.licence_image_url');

        $this->assertStringNotContainsString($application->licence_image->path(), $response->getContent());
    }

    #[Test]
    public function the_list_shows_20_applications_for_each_page(): void
    {
        foreach (range(1, 21) as $day) {
            DriverApplication::factory()->create(['created_at' => Carbon::parse('2027-02-01')->addDays($day)]);
        }
        $lastApplication = DriverApplication::query()->latest()->first();
        $token = $this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel);

        $this->withToken($token)
            ->getJson(route('admin.driver-applications.index'))
            ->assertOk()
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('meta.pagination.total', 21)
            ->assertJsonPath('meta.pagination.per_page', 20)
            ->assertJsonPath('meta.pagination.total_pages', 2);

        $this->withToken($token)
            ->getJson(route('admin.driver-applications.index', ['page' => 2]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $lastApplication->id)
            ->assertJsonPath('meta.pagination.current_page', 2);
    }

    #[Test]
    public function a_rider_on_the_admin_panel_cannot_list_applications(): void
    {
        $this->withToken($this->tokenFor($this->userWithRole(Role::Rider), Channel::AdminPanel))
            ->getJson(route('admin.driver-applications.index'))
            ->assertForbidden();
    }

    #[Test]
    public function an_admin_with_a_user_app_token_cannot_list_applications(): void
    {
        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::UserApp))
            ->getJson(route('admin.driver-applications.index'))
            ->assertForbidden();
    }

    #[Test]
    public function listing_applications_without_a_credential_is_unauthenticated(): void
    {
        $this->getJson(route('admin.driver-applications.index'))
            ->assertUnauthorized();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function statuses(): array
    {
        return [
            'pending' => ['pending'],
            'approved' => ['approved'],
            'rejected' => ['rejected'],
        ];
    }

    #[Test]
    #[DataProvider('statuses')]
    public function an_admin_views_an_application_of_any_status(string $status): void
    {
        $application = DriverApplication::factory()->create(['status' => $status]);

        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->getJson(route('admin.driver-applications.show', $application))
            ->assertOk()
            ->assertJsonPath('data.id', $application->id)
            ->assertJsonPath('data.status', $status);
    }

    #[Test]
    public function the_viewed_application_shows_its_fields_and_the_applicants_id_name_and_email(): void
    {
        $applicant = User::factory()->create(['name' => 'Sara Ali', 'email' => 'sara@example.com']);
        $application = DriverApplication::factory()->for($applicant)->create([
            'vehicle_plate' => 'DXB A 12345',
            'licence_number' => 'LIC123456',
            'licence_expires_at' => '2027-06-30',
        ]);

        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->getJson(route('admin.driver-applications.show', $application))
            ->assertOk()
            ->assertJsonPath('data.vehicle_plate', 'DXB A 12345')
            ->assertJsonPath('data.licence_number', 'LIC123456')
            ->assertJsonPath('data.licence_expires_at', '2027-06-30')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.applicant', [
                'id' => $applicant->id,
                'name' => 'Sara Ali',
                'email' => 'sara@example.com',
            ])
            ->assertJsonMissingPath('data.rejection_reason');
    }

    #[Test]
    public function a_viewed_rejected_application_shows_its_rejection_reason(): void
    {
        $application = DriverApplication::factory()->rejected()->create([
            'rejection_reason' => 'The licence image is blurred.',
        ]);

        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->getJson(route('admin.driver-applications.show', $application))
            ->assertOk()
            ->assertJsonPath('data.rejection_reason', 'The licence image is blurred.');
    }

    /**
     * The fake disk builds a temporary URL as the path with an `expiration` timestamp; the real disk signs it.
     */
    #[Test]
    public function the_viewed_application_has_a_signed_licence_image_link_that_expires_after_5_minutes(): void
    {
        $application = DriverApplication::factory()->create();

        $licenceImageUrl = $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->getJson(route('admin.driver-applications.show', $application))
            ->assertOk()
            ->json('data.licence_image_url');

        parse_str((string) parse_url($licenceImageUrl, PHP_URL_QUERY), $query);
        $this->assertSame((string) Carbon::parse('2027-03-10 10:05:00')->getTimestamp(), $query['expiration']);
        $this->assertStringContainsString($application->licence_image->path(), $licenceImageUrl);
    }

    #[Test]
    public function the_viewed_application_has_no_image_bytes_and_no_raw_image_path(): void
    {
        $application = DriverApplication::factory()->create();
        Storage::disk(DriverApplication::LicenceImageDisk)->put($application->licence_image->path(), 'licence-image-bytes');

        $response = $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->getJson(route('admin.driver-applications.show', $application))
            ->assertOk()
            ->assertJsonMissingPath('data.licence_image');

        $contentWithoutLink = str_replace(
            json_encode($response->json('data.licence_image_url')),
            '',
            $response->getContent(),
        );
        $this->assertStringNotContainsString($application->licence_image->path(), $contentWithoutLink);
        $this->assertStringNotContainsString('licence-image-bytes', $response->getContent());
    }

    #[Test]
    public function viewing_an_unknown_application_is_not_found(): void
    {
        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->getJson(route('admin.driver-applications.show', 999999))
            ->assertNotFound();
    }

    #[Test]
    public function a_rider_on_the_admin_panel_cannot_view_an_application(): void
    {
        $application = DriverApplication::factory()->create();

        $this->withToken($this->tokenFor($this->userWithRole(Role::Rider), Channel::AdminPanel))
            ->getJson(route('admin.driver-applications.show', $application))
            ->assertForbidden();
    }

    #[Test]
    public function viewing_an_application_without_a_credential_is_unauthenticated(): void
    {
        $application = DriverApplication::factory()->create();

        $this->getJson(route('admin.driver-applications.show', $application))
            ->assertUnauthorized();
    }

    private function userWithRole(Role $role): User
    {
        return GrantRole::make()->handle(User::factory()->create(), $role);
    }

    private function tokenFor(User $user, Channel $channel): string
    {
        return $user->createToken('app', [$channel->value])->plainTextToken;
    }
}
