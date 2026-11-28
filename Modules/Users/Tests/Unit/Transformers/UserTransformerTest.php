<?php

namespace Modules\Users\Tests\Unit\Transformers;

use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
