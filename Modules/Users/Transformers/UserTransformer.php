<?php

namespace Modules\Users\Transformers;

use League\Fractal\TransformerAbstract;
use Modules\Users\Models\User;

class UserTransformer extends TransformerAbstract
{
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
}
