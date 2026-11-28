<?php

namespace Modules\Users\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Modules\Users\Enums\Channel;
use Modules\Users\Http\Requests\UpdateUserRequest;
use Modules\Users\Models\User;

class UsersController extends Controller
{
    public function show(Request $request)
    {
        return fractal()
            ->item(Auth::user())
            ->transformWith(User::trnasformer())
            ->parseIncludesWhen($request->credential()?->isChannel(Channel::AdminPanel), 'roles')
            ->respond();
    }

    public function update(UpdateUserRequest $request)
    {
        $user = $request->user();
        $data = $request->toDTO();

        $user->fill(Arr::except($data->toArray(), 'profile_picture'));
        if ($data->isset('profile_picture')) {
            $user->profile_picture = $data->profile_picture;
        }
        $user->save();

        return fractal()
            ->item(Auth::user())
            ->transformWith(User::trnasformer())
            ->parseIncludesWhen($request->credential()?->isChannel(Channel::AdminPanel), 'roles')
            ->respond();
    }
}
