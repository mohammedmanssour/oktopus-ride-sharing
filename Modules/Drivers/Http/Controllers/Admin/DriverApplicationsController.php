<?php

namespace Modules\Drivers\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Drivers\Enums\DriverApplicationStatus;
use Modules\Drivers\Models\DriverApplication;
use Modules\Drivers\Transformers\AdminDriverApplicationTransformer;

class DriverApplicationsController extends Controller
{
    /**
     * An admin lists the pending applications, oldest first, each with its applicant.
     * Two applications made at the same moment are told apart by id.
     */
    public function index(): JsonResponse
    {
        $applications = DriverApplication::query()
            ->with('user')
            ->where('status', DriverApplicationStatus::Pending)
            ->oldest()
            ->oldest('id')
            ->paginate(20);

        return fractal($applications, new AdminDriverApplicationTransformer)->respond();
    }
}
