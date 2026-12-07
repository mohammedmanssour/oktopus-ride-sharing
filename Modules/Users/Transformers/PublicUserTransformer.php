<?php

namespace Modules\Users\Transformers;

use League\Fractal\TransformerAbstract;
use Modules\Users\Models\User;

/**
 * The part of a user that another person in their trip may see: no email, no timezone, no bio.
 */
class PublicUserTransformer extends TransformerAbstract
{
    /**
     * @return array{id: int, name: string, profile_picture: ?string}
     */
    public function transform(User $model): array
    {
        return [
            'id' => $model->id,
            'name' => $model->name,
            'profile_picture' => $model->profile_picture?->url(),
        ];
    }
}
