<?php

namespace Modules\Drivers\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Audit\Support\AuditAdminAction;
use Modules\Drivers\Actions\RejectDriverApplication;
use Modules\Drivers\Events\DriverApplicationRejected;
use Modules\Drivers\Http\Requests\RejectDriverApplicationRequest;
use Modules\Drivers\Models\DriverApplication;
use Modules\Drivers\Transformers\AdminDriverApplicationTransformer;

/**
 * An admin rejects a pending driver application with a reason. The status change and the audit entry commit together.
 */
class DriverApplicationRejectionsController extends Controller
{
    public function store(RejectDriverApplicationRequest $request, DriverApplication $driverApplication): JsonResponse
    {
        $reason = $request->validated('rejection_reason');

        $application = AuditAdminAction::make()
            ->lock($driverApplication)
            ->setOriginalUsing(fn (): array => $driverApplication->toAuditableArray())
            ->setChangesUsing(fn (DriverApplication $result): array => $result->toAuditableArray())
            ->makeEventUsing(fn (DriverApplication $result, array $changes, array $original): DriverApplicationRejected => new DriverApplicationRejected($request->user(), $result, $changes, $original))
            ->watch(fn (): DriverApplication => RejectDriverApplication::make()->handle($driverApplication, $request->user(), $reason));

        return fractal($application, new AdminDriverApplicationTransformer)->respond();
    }
}
