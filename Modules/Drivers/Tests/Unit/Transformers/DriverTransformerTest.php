<?php

namespace Modules\Drivers\Tests\Unit\Transformers;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Drivers\Models\DriverApplication;
use Modules\Drivers\Transformers\DriverTransformer;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DriverTransformerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_gives_the_public_user_and_the_vehicle_plate_of_the_driver_profile(): void
    {
        $driver = User::factory()->create(['name' => 'Omar Said', 'profile_picture' => 'profiles/omar.png']);
        DriverApplication::factory()->for($driver)->rejected()->create(['vehicle_plate' => 'OLD 111']);
        DriverApplication::factory()->for($driver)->approved()->create(['vehicle_plate' => 'DXB 4521']);

        $data = fractal()->item($driver)->transformWith(new DriverTransformer)->toArray()['data'];

        $this->assertSame([
            'id' => $driver->id,
            'name' => 'Omar Said',
            'profile_picture' => url('storage/profiles/omar.png'),
            'vehicle_plate' => 'DXB 4521',
        ], $data);
    }
}
