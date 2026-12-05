<?php

namespace Modules\Cities\Tests\Feature\Http\Controllers;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\Audit\Models\AuditEntry;
use Modules\Cities\Actions\CreateCity;
use Modules\Cities\Actions\UpdateCity;
use Modules\Cities\Data\CityData;
use Modules\Cities\Models\City;
use Modules\Cities\Models\Tariff;
use Modules\Users\Actions\GrantRole;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;
use Modules\Users\Tests\Support\StartsNextRequest;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CitiesControllerTest extends TestCase
{
    use RefreshDatabase;
    use StartsNextRequest;

    #[Test]
    public function an_admin_on_the_admin_panel_creates_a_city_with_its_first_tariff(): void
    {
        $response = $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->postJson(route('admin.cities.store'), $this->dubai())
            ->assertCreated();

        $city = City::query()->sole();
        $tariff = Tariff::query()->sole();
        $this->assertSame($tariff->id, $city->current_tariff_id);

        $response
            ->assertJsonPath('data.id', $city->id)
            ->assertJsonPath('data.name', 'Dubai')
            ->assertJsonPath('data.current_tariff.data.id', $tariff->id)
            ->assertJsonPath('data.current_tariff.data.currency', 'AED')
            ->assertJsonPath('data.current_tariff.data.base_fare', [
                'raw' => '500',
                'decimal' => 5,
                'currency' => 'AED',
                'formatted' => "AED\u{00A0}5.00",
            ])
            ->assertJsonPath('data.current_tariff.data.per_km_fare.raw', '200')
            ->assertJsonPath('data.current_tariff.data.per_minute_fare.raw', '50')
            ->assertJsonPath('data.current_tariff.data.minimum_fare.raw', '1500')
            ->assertJsonPath('data.current_tariff.data.platform_fee', 12.5);
    }

    #[Test]
    public function creating_a_city_leaves_one_audit_entry_with_no_before_and_the_full_city_after(): void
    {
        $this->freezeSecond();
        $admin = $this->userWithRole(Role::Admin);

        $this->withToken($this->tokenFor($admin, Channel::AdminPanel))
            ->postJson(route('admin.cities.store'), $this->dubai())
            ->assertCreated();

        $city = City::query()->sole();
        $entry = AuditEntry::query()->sole();
        $this->assertSame($admin->id, $entry->admin_id);
        $this->assertSame('city.created', $entry->action);
        $this->assertSame($city->getMorphClass(), $entry->record_type);
        $this->assertSame($city->id, $entry->record_id);
        $this->assertNull($entry->original);
        $this->assertSame($this->dubaiAuditValues($city->current_tariff_id), $entry->changes);
        $this->assertTrue($entry->created_at->equalTo(now()));
    }

    #[Test]
    public function a_failed_audit_write_keeps_the_new_city_answers_created_and_reports_the_error(): void
    {
        Exceptions::fake();
        $token = $this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel);
        Schema::drop('audit_entries');

        $this->withToken($token)
            ->postJson(route('admin.cities.store'), $this->dubai())
            ->assertCreated();

        $this->assertSame(1, City::query()->count());
        Exceptions::assertReported(QueryException::class);
    }

    #[Test]
    public function an_invalid_payload_is_unprocessable(): void
    {
        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->postJson(route('admin.cities.store'), [...$this->dubai(), 'platform_fee' => 120])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['platform_fee']);

        $this->assertSame(0, City::query()->count());
    }

    #[Test]
    public function a_rider_on_the_admin_panel_is_forbidden(): void
    {
        $this->withToken($this->tokenFor($this->userWithRole(Role::Rider), Channel::AdminPanel))
            ->postJson(route('admin.cities.store'), $this->dubai())
            ->assertForbidden();

        $this->assertSame(0, City::query()->count());
    }

    #[Test]
    public function an_admin_with_a_user_app_token_is_forbidden(): void
    {
        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::UserApp))
            ->postJson(route('admin.cities.store'), $this->dubai())
            ->assertForbidden();

        $this->assertSame(0, City::query()->count());
    }

    #[Test]
    public function a_request_without_a_credential_is_unauthenticated(): void
    {
        $this->postJson(route('admin.cities.store'), $this->dubai())
            ->assertUnauthorized();

        $this->assertSame(0, City::query()->count());
    }

    #[Test]
    public function an_admin_changes_one_fare_and_gets_the_city_with_its_new_tariff(): void
    {
        $city = $this->dubaiCity();
        $oldTariff = $city->currentTariff;

        $response = $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->putJson(route('admin.cities.update', $city), [...$this->dubai(), 'per_km_fare' => 250])
            ->assertOk();

        $city->refresh();
        $this->assertSame(2, Tariff::query()->count());
        $this->assertNotSame($oldTariff->id, $city->current_tariff_id);
        $this->assertSame('200', $oldTariff->fresh()->per_km_fare->getAmount());

        $response
            ->assertJsonPath('data.id', $city->id)
            ->assertJsonPath('data.name', 'Dubai')
            ->assertJsonPath('data.current_tariff.data.id', $city->current_tariff_id)
            ->assertJsonPath('data.current_tariff.data.per_km_fare.raw', '250')
            ->assertJsonPath('data.current_tariff.data.base_fare.raw', '500')
            ->assertJsonPath('data.current_tariff.data.platform_fee', 12.5);
    }

    #[Test]
    public function an_admin_changes_the_currency_and_gets_a_tariff_in_it(): void
    {
        config(['cities.currencies' => ['AED', 'USD']]);
        $city = $this->dubaiCity();

        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->putJson(route('admin.cities.update', $city), [...$this->dubai(), 'currency' => 'USD'])
            ->assertOk()
            ->assertJsonPath('data.current_tariff.data.currency', 'USD')
            ->assertJsonPath('data.current_tariff.data.base_fare.currency', 'USD');

        $this->assertSame(2, Tariff::query()->count());
    }

    #[Test]
    public function the_same_values_again_change_nothing(): void
    {
        $city = $this->dubaiCity();
        $updatedAt = $city->updated_at;
        $this->travel(1)->hours();

        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->putJson(route('admin.cities.update', $city), $this->dubai())
            ->assertOk()
            ->assertJsonPath('data.current_tariff.data.id', $city->current_tariff_id);

        $this->assertSame(1, Tariff::query()->count());
        $this->assertEquals($updatedAt, $city->refresh()->updated_at);
    }

    #[Test]
    public function changing_only_the_name_leaves_one_audit_entry_with_the_full_city_before_and_after(): void
    {
        $city = $this->dubaiCity();
        $admin = $this->userWithRole(Role::Admin);

        $this->withToken($this->tokenFor($admin, Channel::AdminPanel))
            ->putJson(route('admin.cities.update', $city), [...$this->dubai(), 'name' => 'Dubai City'])
            ->assertOk();

        $entry = AuditEntry::query()->sole();
        $this->assertSame($admin->id, $entry->admin_id);
        $this->assertSame('city.updated', $entry->action);
        $this->assertSame($city->getMorphClass(), $entry->record_type);
        $this->assertSame($city->id, $entry->record_id);
        $this->assertSame($this->dubaiAuditValues($city->current_tariff_id), $entry->original);
        $this->assertSame($this->dubaiAuditValues($city->current_tariff_id, name: 'Dubai City'), $entry->changes);
    }

    #[Test]
    public function changing_the_name_and_the_tariff_leaves_one_audit_entry_with_the_old_and_new_tariff(): void
    {
        $city = $this->dubaiCity();
        $oldTariffId = $city->current_tariff_id;
        $admin = $this->userWithRole(Role::Admin);

        $this->withToken($this->tokenFor($admin, Channel::AdminPanel))
            ->putJson(route('admin.cities.update', $city), [...$this->dubai(), 'name' => 'Dubai City', 'per_km_fare' => 250])
            ->assertOk();

        $newTariffId = $city->refresh()->current_tariff_id;
        $this->assertNotSame($oldTariffId, $newTariffId);
        $entry = AuditEntry::query()->sole();
        $this->assertSame($admin->id, $entry->admin_id);
        $this->assertSame('city.updated', $entry->action);
        $this->assertSame($city->getMorphClass(), $entry->record_type);
        $this->assertSame($city->id, $entry->record_id);
        $this->assertSame($this->dubaiAuditValues($oldTariffId), $entry->original);
        $this->assertSame($this->dubaiAuditValues($newTariffId, name: 'Dubai City', perKmFare: 250), $entry->changes);
    }

    #[Test]
    public function saving_a_city_with_the_same_name_and_tariff_leaves_no_audit_entry(): void
    {
        $city = $this->dubaiCity();

        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->putJson(route('admin.cities.update', $city), $this->dubai())
            ->assertOk();

        $this->assertSame(0, AuditEntry::query()->count());
    }

    #[Test]
    public function a_failed_audit_write_keeps_the_city_change_answers_ok_and_reports_the_error(): void
    {
        Exceptions::fake();
        $city = $this->dubaiCity();
        $token = $this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel);
        Schema::drop('audit_entries');

        $this->withToken($token)
            ->putJson(route('admin.cities.update', $city), [...$this->dubai(), 'name' => 'Dubai City'])
            ->assertOk();

        $this->assertSame('Dubai City', $city->refresh()->name);
        Exceptions::assertReported(QueryException::class);
    }

    #[Test]
    public function the_audit_entry_before_holds_the_name_changed_after_the_request_loaded_the_city(): void
    {
        $city = $this->dubaiCity();
        Route::bind('city', function (string $id): City {
            $city = City::query()->findOrFail($id);
            City::query()->whereKey($id)->update(['name' => 'Dubai Old Town']);

            return $city;
        });

        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->putJson(route('admin.cities.update', $city), [...$this->dubai(), 'name' => 'Dubai City'])
            ->assertOk();

        $entry = AuditEntry::query()->sole();
        $this->assertSame($this->dubaiAuditValues($city->current_tariff_id, name: 'Dubai Old Town'), $entry->original);
        $this->assertSame($this->dubaiAuditValues($city->current_tariff_id, name: 'Dubai City'), $entry->changes);
    }

    #[Test]
    public function an_audit_entry_stays_after_its_city_is_deleted_and_keeps_the_record_id(): void
    {
        $admin = $this->userWithRole(Role::Admin);
        $this->withToken($this->tokenFor($admin, Channel::AdminPanel))
            ->postJson(route('admin.cities.store'), $this->dubai())
            ->assertCreated();
        $city = City::query()->sole();

        $this->deleteCityWithItsTariffs($city);

        $entry = AuditEntry::query()->sole();
        $this->assertSame($city->id, $entry->record_id);
        $this->assertSame($admin->id, $entry->admin_id);
    }

    #[Test]
    public function an_update_with_a_missing_field_is_unprocessable(): void
    {
        $city = $this->dubaiCity();

        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->putJson(route('admin.cities.update', $city), Arr::except($this->dubai(), 'minimum_fare'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['minimum_fare']);

        $this->assertSame(1, Tariff::query()->count());
    }

    #[Test]
    public function an_update_with_a_platform_fee_of_120_percent_is_unprocessable(): void
    {
        $city = $this->dubaiCity();

        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->putJson(route('admin.cities.update', $city), [...$this->dubai(), 'platform_fee' => 120])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['platform_fee']);

        $this->assertSame(1, Tariff::query()->count());
    }

    #[Test]
    public function an_unknown_city_is_not_found(): void
    {
        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->putJson(route('admin.cities.update', 999), $this->dubai())
            ->assertNotFound();
    }

    #[Test]
    public function a_rider_on_the_admin_panel_cannot_update_a_city(): void
    {
        $city = $this->dubaiCity();

        $this->withToken($this->tokenFor($this->userWithRole(Role::Rider), Channel::AdminPanel))
            ->putJson(route('admin.cities.update', $city), [...$this->dubai(), 'name' => 'Dubai City'])
            ->assertForbidden();

        $this->assertSame('Dubai', $city->refresh()->name);
    }

    #[Test]
    public function an_update_without_a_credential_is_unauthenticated(): void
    {
        $city = $this->dubaiCity();

        $this->putJson(route('admin.cities.update', $city), [...$this->dubai(), 'name' => 'Dubai City'])
            ->assertUnauthorized();

        $this->assertSame('Dubai', $city->refresh()->name);
    }

    #[Test]
    public function an_admin_lists_each_city_once_with_its_current_tariff_only(): void
    {
        $dubai = $this->dubaiWithChangedPerKmFare();
        $oldTariff = Tariff::query()->whereKeyNot($dubai->current_tariff_id)->sole();
        $abuDhabi = City::factory()->create(['name' => 'Abu Dhabi']);

        $response = $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->getJson(route('admin.cities.index'))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $abuDhabi->id)
            ->assertJsonPath('data.0.current_tariff.data.id', $abuDhabi->current_tariff_id)
            ->assertJsonPath('data.1.id', $dubai->id)
            ->assertJsonPath('data.1.name', 'Dubai')
            ->assertJsonPath('data.1.current_tariff.data.id', $dubai->current_tariff_id)
            ->assertJsonPath('data.1.current_tariff.data.per_km_fare.raw', '250')
            ->assertJsonPath('data.1.current_tariff.data.base_fare.raw', '500')
            ->assertJsonPath('meta.pagination.total', 2);

        $this->assertNotContains($oldTariff->id, $response->json('data.*.current_tariff.data.id'));
    }

    #[Test]
    public function the_list_query_count_does_not_grow_with_the_number_of_cities(): void
    {
        $admin = $this->userWithRole(Role::Admin);
        City::factory()->create();
        $token = $this->tokenFor($admin, Channel::AdminPanel);

        $queriesForOneCity = $this->countQueries(fn () => $this->withToken($token)->getJson(route('admin.cities.index'))->assertJsonCount(1, 'data'));

        City::factory()->count(5)->create();
        $token = $this->tokenFor($admin, Channel::AdminPanel);

        $queriesForSixCities = $this->countQueries(fn () => $this->withToken($token)->getJson(route('admin.cities.index'))->assertJsonCount(6, 'data'));

        $this->assertSame($queriesForOneCity, $queriesForSixCities);
    }

    #[Test]
    public function the_list_shows_20_cities_for_each_page(): void
    {
        foreach (range(1, 21) as $number) {
            City::factory()->create(['name' => sprintf('City %02d', $number)]);
        }
        $token = $this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel);

        $this->withToken($token)
            ->getJson(route('admin.cities.index'))
            ->assertOk()
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('data.0.name', 'City 01')
            ->assertJsonPath('data.19.name', 'City 20')
            ->assertJsonPath('meta.pagination.total', 21)
            ->assertJsonPath('meta.pagination.per_page', 20)
            ->assertJsonPath('meta.pagination.total_pages', 2);

        $this->withToken($token)
            ->getJson(route('admin.cities.index', ['page' => 2]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'City 21')
            ->assertJsonPath('meta.pagination.current_page', 2);
    }

    #[Test]
    public function a_rider_on_the_admin_panel_cannot_list_cities(): void
    {
        $this->withToken($this->tokenFor($this->userWithRole(Role::Rider), Channel::AdminPanel))
            ->getJson(route('admin.cities.index'))
            ->assertForbidden();
    }

    #[Test]
    public function an_admin_with_a_user_app_token_cannot_list_cities(): void
    {
        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::UserApp))
            ->getJson(route('admin.cities.index'))
            ->assertForbidden();
    }

    #[Test]
    public function listing_cities_without_a_credential_is_unauthenticated(): void
    {
        $this->getJson(route('admin.cities.index'))
            ->assertUnauthorized();
    }

    #[Test]
    public function a_rider_lists_cities_with_each_ones_current_tariff(): void
    {
        $dubai = $this->dubaiWithChangedPerKmFare();
        $abuDhabi = City::factory()->create(['name' => 'Abu Dhabi']);

        $this->withToken($this->tokenFor($this->userWithRole(Role::Rider), Channel::UserApp))
            ->getJson(route('cities.index'))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $abuDhabi->id)
            ->assertJsonPath('data.0.current_tariff.data.id', $abuDhabi->current_tariff_id)
            ->assertJsonPath('data.1.id', $dubai->id)
            ->assertJsonPath('data.1.name', 'Dubai')
            ->assertJsonPath('data.1.current_tariff.data.id', $dubai->current_tariff_id)
            ->assertJsonPath('data.1.current_tariff.data.per_km_fare.raw', '250')
            ->assertJsonPath('data.1.current_tariff.data.platform_fee', 12.5);
    }

    #[Test]
    public function a_rider_views_a_city_with_its_current_tariff_not_an_older_one(): void
    {
        $dubai = $this->dubaiWithChangedPerKmFare();
        $oldTariff = Tariff::query()->whereKeyNot($dubai->current_tariff_id)->sole();

        $response = $this->withToken($this->tokenFor($this->userWithRole(Role::Rider), Channel::UserApp))
            ->getJson(route('cities.show', $dubai))
            ->assertOk()
            ->assertJsonPath('data.id', $dubai->id)
            ->assertJsonPath('data.name', 'Dubai')
            ->assertJsonPath('data.current_tariff.data.id', $dubai->current_tariff_id)
            ->assertJsonPath('data.current_tariff.data.currency', 'AED')
            ->assertJsonPath('data.current_tariff.data.per_km_fare.raw', '250')
            ->assertJsonPath('data.current_tariff.data.base_fare.raw', '500')
            ->assertJsonPath('data.current_tariff.data.per_minute_fare.raw', '50')
            ->assertJsonPath('data.current_tariff.data.minimum_fare.raw', '1500')
            ->assertJsonPath('data.current_tariff.data.platform_fee', 12.5);

        $this->assertNotSame($oldTariff->id, $response->json('data.current_tariff.data.id'));
    }

    #[Test]
    public function a_rider_viewing_an_unknown_city_is_not_found(): void
    {
        $this->withToken($this->tokenFor($this->userWithRole(Role::Rider), Channel::UserApp))
            ->getJson(route('cities.show', 999))
            ->assertNotFound();
    }

    #[Test]
    public function viewing_a_city_without_a_credential_is_unauthenticated(): void
    {
        $this->getJson(route('cities.show', $this->dubaiCity()))
            ->assertUnauthorized();
    }

    #[Test]
    public function listing_cities_on_the_user_app_without_a_credential_is_unauthenticated(): void
    {
        $this->getJson(route('cities.index'))
            ->assertUnauthorized();
    }

    private function dubaiWithChangedPerKmFare(): City
    {
        return UpdateCity::make()->handle($this->dubaiCity(), CityData::fromArray([
            'name' => 'Dubai',
            'tariff' => [...Arr::except($this->dubai(), 'name'), 'per_km_fare' => 250],
        ]));
    }

    /**
     * The app has no way to delete a city, and its tariffs block a plain delete, so the test removes them first.
     */
    private function deleteCityWithItsTariffs(City $city): void
    {
        $city->currentTariff()->dissociate()->save();
        $city->tariffs()->delete();
        $city->delete();
    }

    private function countQueries(callable $callback): int
    {
        $this->startNextRequest();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $callback();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    private function dubaiCity(): City
    {
        return CreateCity::make()->handle(CityData::fromArray(['name' => 'Dubai', 'tariff' => Arr::except($this->dubai(), 'name')]))->refresh();
    }

    /**
     * Dubai's audit values, with the fares in minor units and the platform fee in basis points.
     *
     * @return array<string, mixed>
     */
    private function dubaiAuditValues(int $tariffId, string $name = 'Dubai', int $perKmFare = 200): array
    {
        return [
            'name' => $name,
            'tariff' => [
                'id' => $tariffId,
                'currency' => 'AED',
                'base_fare' => 500,
                'per_km_fare' => $perKmFare,
                'per_minute_fare' => 50,
                'minimum_fare' => 1500,
                'platform_fee' => 1250,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function dubai(): array
    {
        return [
            'name' => 'Dubai',
            'currency' => 'AED',
            'base_fare' => 500,
            'per_km_fare' => 200,
            'per_minute_fare' => 50,
            'minimum_fare' => 1500,
            'platform_fee' => 12.5,
        ];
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
