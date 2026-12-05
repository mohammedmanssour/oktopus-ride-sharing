<?php

namespace Modules\Users\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Audit\Support\AuditAdminAction;
use Modules\Users\Actions\GrantRole;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Events\AdminGranted;
use Modules\Users\Models\User;

/**
 * An admin makes another user an admin. Granting to an existing admin is a no-op.
 * Every successful call publishes AdminGranted inside the grant's transaction; the audit log skips a no-op.
 */
class GrantAdminController extends Controller
{
    public function __invoke(Request $request, User $user): JsonResponse
    {
        $user = AuditAdminAction::make()
            ->lock($user)
            ->setOriginalUsing(fn (): array => $user->toAuditableArray())
            ->setChangesUsing(fn (User $result): array => $result->toAuditableArray())
            ->makeEventUsing(fn (User $result, array $changes, array $original): AdminGranted => new AdminGranted($request->user(), $result, $changes, $original))
            ->watch(fn (): User => GrantRole::make()->handle($user, Role::Admin));

        return fractal()
            ->item($user)
            ->transformWith(User::trnasformer())
            ->parseIncludesWhen($request->credential()?->isChannel(Channel::AdminPanel), 'roles')
            ->respond();
    }
}
