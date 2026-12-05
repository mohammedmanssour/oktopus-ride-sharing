<?php

namespace Modules\Drivers\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Audit\Support\AuditAdminAction;
use Modules\Drivers\Actions\ApproveDriverApplication;
use Modules\Drivers\Events\DriverApplicationApproved;
use Modules\Drivers\Models\DriverApplication;
use Modules\Drivers\Transformers\AdminDriverApplicationTransformer;

/**
 * An admin approves a pending driver application. The status change, the driver role and the audit entry commit together.
 */
class ApproveDriverApplicationController extends Controller
{
    public function __invoke(Request $request, DriverApplication $driverApplication): JsonResponse
    {
        $application = AuditAdminAction::make()
            ->lock($driverApplication)
            ->setOriginalUsing(fn (): array => $driverApplication->toAuditableArray())
            ->setChangesUsing(fn (DriverApplication $result): array => $result->toAuditableArray())
            ->makeEventUsing(fn (DriverApplication $result, array $changes, array $original): DriverApplicationApproved => new DriverApplicationApproved($request->user(), $result, $changes, $original))
            ->watch(fn (): DriverApplication => ApproveDriverApplication::make()->handle($driverApplication, $request->user()));

        return fractal($application, new AdminDriverApplicationTransformer)->respond();
    }
}
