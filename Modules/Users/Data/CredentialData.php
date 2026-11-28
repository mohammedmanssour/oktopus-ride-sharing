<?php

namespace Modules\Users\Data;

use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Modules\Users\Enums\Channel;
use Modules\Users\Models\User;

/**
 * Who made the current request, and which channel their credential was issued for (ADR 0001).
 */
class CredentialData
{
    public function __construct(
        public readonly User $user,
        public readonly Channel $channel,
    ) {}

    public function isChannel(Channel $channel): bool
    {
        return $this->channel === $channel;
    }

    /**
     * Null when the request has no user, or its credential carries no channel.
     */
    public static function fromRequest(Request $request): ?static
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return null;
        }

        $channel = self::channelOf($user, $request);

        if (! $channel) {
            return null;
        }

        return new static($user, $channel);
    }

    /**
     * A session request gets a TransientToken whose can() is always true, so only a real
     * PersonalAccessToken is asked; a session is read by its `channel` key.
     */
    private static function channelOf(User $user, Request $request): ?Channel
    {
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            return collect(Channel::cases())->first(fn (Channel $channel) => $token->can($channel->value));
        }

        if (! $request->hasSession()) {
            return null;
        }

        return Channel::tryFrom((string) $request->session()->get('channel'));
    }
}
