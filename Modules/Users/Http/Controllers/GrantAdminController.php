<?php

namespace Modules\Users\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Users\Actions\GrantRole;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Events\AdminGranted;
use Modules\Users\Models\User;

/**
 * An admin makes another user an admin. Granting to an existing admin is a no-op.
 * Every successful call publishes AdminGranted, after the grant commits; the audit log skips a no-op.
 */
class GrantAdminController extends Controller
{
    public function __invoke(Request $request, User $user): JsonResponse
    {
        $original = $user->toAuditableArray();
        $user = GrantRole::make()->handle($user, Role::Admin);
        event(new AdminGranted($request->user(), $user, $user->toAuditableArray(), $original));

        return fractal()
            ->item($user)
            ->transformWith(User::trnasformer())
            ->parseIncludesWhen($request->credential()?->isChannel(Channel::AdminPanel), 'roles')
            ->respond();
    }
}
