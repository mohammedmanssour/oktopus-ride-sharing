<?php

namespace Modules\Users\Tests\Unit\Transformers;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Users\Actions\GrantRole;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;
use Modules\Users\Tests\Support\HasTestUser;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class UserTransformerTest extends TestCase
{
    use HasTestUser, RefreshDatabase;

    #[Test]
    public function it_transforms_user()
    {
        $transformed = fractal()->item($this->user())->transformWith(User::trnasformer())->toArray();
        $data = $transformed['data'];

        $this->assertEquals($this->user()->id, $data['id']);
        $this->assertEquals($this->user()->name, $data['name']);
        $this->assertEquals($this->user()->email, $data['email']);
        $this->assertEquals($this->user()->timezone, $data['timezone']);
        $this->assertEquals($this->user()->bio, $data['bio']);
        $this->assertEquals($this->user()->profile_picture->url(), $data['profile_picture']);
    }

    #[Test]
    public function it_leaves_roles_out_unless_included(): void
    {
        $data = fractal()->item($this->user())->transformWith(User::trnasformer())->toArray()['data'];

        $this->assertArrayNotHasKey('roles', $data);
    }

    #[Test]
    public function it_lists_the_users_role_names_when_roles_are_included(): void
    {
        $user = User::factory()->create();
        GrantRole::make()->handle($user, Role::Rider);
        GrantRole::make()->handle($user, Role::Admin);

        $data = fractal()->item($user)->transformWith(User::trnasformer())->parseIncludes(['roles'])->toArray()['data'];

        $this->assertEqualsCanonicalizing(['rider', 'admin'], $data['roles']);
    }
}
