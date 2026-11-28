<?php

namespace Modules\Shared\Middlewares;

use Closure;
use Illuminate\Http\JsonResponse;

class ProfileJsonResponse
{
    public function handle($request, Closure $next)
    {
        $response = $next($request);

        if (
            $response instanceof JsonResponse &&
            app()->bound('debugbar') &&
            app('debugbar')->isEnabled() &&
            is_object($response->getData())
        ) {
            $data = app('debugbar')->getData();
            $response->setData($response->getData(true) + [
                '_debugbar' => [
                    'queries' => $data['queries'],
                    'time' => $data['time'],
                    'memory' => $data['memory'],
                ],
            ]);
        }

        return $response;
    }
}
