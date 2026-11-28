<?php

namespace Modules\Users\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\Users\Enums\Channel;
use Modules\Users\Models\User;

class UserLoggedIn
{
    use Dispatchable, SerializesModels;

    /**
     * @param  Channel  $channel  the channel the new credential was issued for
     */
    public function __construct(public User $user, public Channel $channel) {}
}
