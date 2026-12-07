<?php

namespace Modules\Users\Tests\Unit\Transformers;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Users\Models\User;
use Modules\Users\Transformers\PublicUserTransformer;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PublicUserTransformerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_gives_only_the_id_the_name_and_the_profile_picture_url(): void
    {
        $user = User::factory()->create(['name' => 'Sara Ali', 'profile_picture' => 'profiles/sara.png']);

        $data = fractal()->item($user)->transformWith(new PublicUserTransformer)->toArray()['data'];

        $this->assertSame([
            'id' => $user->id,
            'name' => 'Sara Ali',
            'profile_picture' => url('storage/profiles/sara.png'),
        ], $data);
    }

    #[Test]
    public function a_user_without_a_profile_picture_gives_null(): void
    {
        $user = User::factory()->create(['profile_picture' => null]);

        $data = fractal()->item($user)->transformWith(new PublicUserTransformer)->toArray()['data'];

        $this->assertNull($data['profile_picture']);
    }
}
