<?php

namespace Modules\Drivers\Tests\Unit\Http\Requests;

use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Drivers\Data\DriverApplicationData;
use Modules\Drivers\Http\Requests\StoreDriverApplicationRequest;
use MohammedManssour\FormRequestTester\TestsFormRequests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class StoreDriverApplicationRequestTest extends TestCase
{
    use TestsFormRequests;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-03-10 10:00:00');
    }

    #[Test]
    public function a_driver_application_passes_validation(): void
    {
        $this->formRequest(StoreDriverApplicationRequest::class)
            ->post($this->validPayload())
            ->assertAuthorized()
            ->assertValidationPassed()
            ->assertValidationData(['vehicle_plate', 'licence_number', 'licence_expires_at', 'licence_image']);
    }

    /**
     * @param  array<string, mixed|Closure(): mixed>  $overrides
     */
    #[Test]
    #[DataProvider('edgeValuesProvider')]
    public function edge_values_pass_validation(array $overrides): void
    {
        $this->formRequest(StoreDriverApplicationRequest::class)
            ->post($this->validPayload($overrides))
            ->assertValidationPassed();
    }

    /**
     * @return array<string, array{array<string, mixed|Closure(): mixed>}>
     */
    public static function edgeValuesProvider(): array
    {
        return [
            'a licence that expires today' => [['licence_expires_at' => '2027-03-10']],
            'a plate and a licence number of 32 characters' => [['vehicle_plate' => str_repeat('A', 32), 'licence_number' => str_repeat('B', 32)]],
            'a PNG image' => [['licence_image' => fn (): UploadedFile => UploadedFile::fake()->image('licence.png')]],
            'a PDF' => [['licence_image' => fn (): UploadedFile => UploadedFile::fake()->create('licence.pdf', 100, 'application/pdf')]],
            'an image of exactly 5 MB' => [['licence_image' => fn (): UploadedFile => UploadedFile::fake()->image('licence.jpg')->size(5 * 1024)]],
        ];
    }

    /**
     * @param  array<string, mixed|Closure(): mixed>  $overrides
     * @param  list<string>  $errors
     */
    #[Test]
    #[DataProvider('invalidDataProvider')]
    public function invalid_data_fails_validation(array $overrides, array $errors): void
    {
        $this->formRequest(StoreDriverApplicationRequest::class)
            ->post($this->validPayload($overrides))
            ->assertValidationFailed()
            ->assertValidationErrors($errors);
    }

    /**
     * @return array<string, array{array<string, mixed|Closure(): mixed>, list<string>}>
     */
    public static function invalidDataProvider(): array
    {
        return [
            'every field missing' => [
                ['vehicle_plate' => null, 'licence_number' => null, 'licence_expires_at' => null, 'licence_image' => null],
                ['vehicle_plate', 'licence_number', 'licence_expires_at', 'licence_image'],
            ],
            'a plate over 32 characters' => [['vehicle_plate' => str_repeat('A', 33)], ['vehicle_plate']],
            'a licence number over 32 characters' => [['licence_number' => str_repeat('B', 33)], ['licence_number']],
            'a plate that is not a string' => [['vehicle_plate' => ['DXB']], ['vehicle_plate']],
            'a licence number that is not a string' => [['licence_number' => 12345], ['licence_number']],
            'a licence that expired yesterday' => [['licence_expires_at' => '2027-03-09'], ['licence_expires_at']],
            'an expiry that is not a date' => [['licence_expires_at' => 'soon'], ['licence_expires_at']],
            'an expiry with a time' => [['licence_expires_at' => '2027-06-30 10:00:00'], ['licence_expires_at']],
            'an image that is not a file' => [['licence_image' => 'licence.jpg'], ['licence_image']],
            'a GIF image' => [['licence_image' => fn (): UploadedFile => UploadedFile::fake()->image('licence.gif')], ['licence_image']],
            'a text file' => [['licence_image' => fn (): UploadedFile => UploadedFile::fake()->create('licence.txt', 1, 'text/plain')], ['licence_image']],
            'an image over 5 MB' => [['licence_image' => fn (): UploadedFile => UploadedFile::fake()->image('licence.jpg')->size(5 * 1024 + 1)], ['licence_image']],
        ];
    }

    #[Test]
    public function today_is_the_date_in_the_app_time_zone_not_in_utc(): void
    {
        $this->useAppTimeZone('Asia/Dubai');
        Carbon::setTestNow(Carbon::parse('2027-03-10 22:00:00', 'UTC'));

        $this->formRequest(StoreDriverApplicationRequest::class)
            ->post($this->validPayload(['licence_expires_at' => '2027-03-10']))
            ->assertValidationFailed()
            ->assertValidationErrors(['licence_expires_at']);

        $this->formRequest(StoreDriverApplicationRequest::class)
            ->post($this->validPayload(['licence_expires_at' => '2027-03-11']))
            ->assertValidationPassed();
    }

    #[Test]
    public function it_maps_to_driver_application_data_with_the_licence_number_and_plate_normalised(): void
    {
        $image = UploadedFile::fake()->image('licence.jpg');

        $data = $this->formRequest(StoreDriverApplicationRequest::class)
            ->post([
                'vehicle_plate' => '  dxb a 12345 ',
                'licence_number' => ' ab 12 3 ',
                'licence_expires_at' => '2027-06-30',
                'licence_image' => $image,
            ])
            ->assertValidationPassed()
            ->formRequest()
            ->toDTO();

        $this->assertInstanceOf(DriverApplicationData::class, $data);
        $this->assertSame('DXB A 12345', $data->vehicle_plate);
        $this->assertSame('AB123', $data->licence_number);
        $this->assertSame('2027-06-30 00:00:00', $data->licence_expires_at->toDateTimeString());
        $this->assertSame($image, $data->licence_image);
    }

    /**
     * Sets the app time zone the way the framework does at boot, and puts the previous one back after the test.
     */
    private function useAppTimeZone(string $timeZone): void
    {
        $previous = date_default_timezone_get();
        $this->beforeApplicationDestroyed(fn (): bool => date_default_timezone_set($previous));

        config(['app.timezone' => $timeZone]);
        date_default_timezone_set($timeZone);
    }

    /**
     * @param  array<string, mixed|Closure(): mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validPayload(array $overrides = []): array
    {
        $payload = [
            'vehicle_plate' => 'DXB A 12345',
            'licence_number' => 'LIC'.Str::random(6),
            'licence_expires_at' => '2027-06-30',
            'licence_image' => UploadedFile::fake()->image('licence.jpg'),
            ...$overrides,
        ];

        return array_map(fn (mixed $value): mixed => $value instanceof Closure ? $value() : $value, $payload);
    }
}
