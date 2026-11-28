<?php

namespace Modules\Users\Transformers;

use League\Fractal\Resource\Primitive;
use League\Fractal\TransformerAbstract;
use Modules\Users\Models\User;

class UserTransformer extends TransformerAbstract
{
    /**
     * @var list<string>
     */
    protected array $availableIncludes = ['roles'];

    public function transform(User $model): array
    {
        return [
            'id' => $model->id,
            'name' => $model->name,
            'email' => $model->email,
            'created_at' => $model->created_at,
            'timezone' => $model->timezone,
            'bio' => $model->bio,
            'profile_picture' => $model->profile_picture?->url(),
        ];
    }

    public function includeRoles(User $model): Primitive
    {
        return $this->primitive($model->getRoleNames()->all());
    }
}
