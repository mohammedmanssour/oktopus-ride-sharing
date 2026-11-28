<?php

namespace Modules\Shared\Providers;

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\ServiceProvider;
use Illuminate\Testing\TestResponse;
use League\Fractal\TransformerAbstract;
use Modules\Shared\Mixins\EloquentCollectionMixin;
use Modules\Shared\Mixins\FractalMixin;
use Modules\Shared\Mixins\HttpClientRequestMixin;
use Modules\Shared\Mixins\RequestMixin;
use Spatie\Fractal\Fractal;

class MacrosServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        Date::macro('useAppTimezone', fn () => $this->setTimezone(config('app.timezone')));
        Date::macro('useUserTimezone', function ($user) {
            $userTz = $user->getTimezone();
            if ($userTz == config('app.timezone')) {
                return $this;
            }

            return $this->setTimezone($userTz);
        });

        TestResponse::macro('assertHttpResource', function (Collection|Model $resource, TransformerAbstract $transformer, array $includes = [], array $meta = [], $paginator = null) {
            $fractal = fractal();
            if ($resource instanceof Model) {
                $fractal->item($resource);
            } else {
                $fractal->collection($resource);
            }

            $fractal = $fractal->transformWith($transformer)
                ->parseIncludes($includes)
                ->addMeta($meta);

            if ($paginator) {
                $fractal->paginateWith($paginator);
            }

            $expected = $fractal
                ->respond()
                ->getData(true);

            return $this->assertJson($expected);
        });

        Request::mixin(new RequestMixin);
        ClientRequest::mixin(new HttpClientRequestMixin);
        EloquentCollection::mixin(new EloquentCollectionMixin);
        Fractal::mixin(new FractalMixin);
    }
}
