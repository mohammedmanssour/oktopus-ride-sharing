<?php

namespace Modules\Cities\Events;

use Modules\Cities\Models\City;
use Modules\Shared\Events\AdminAction;
use Modules\Users\Models\User;

/**
 * An admin created a city with its first tariff through the admin panel. The city did not exist before, so its original is null.
 */
class CityCreated extends AdminAction
{
    /**
     * @param  User  $admin  the admin who created the city
     * @param  City  $city  the created city
     * @param  array<string, mixed>  $changes  the city's audit values, see City::toAuditableArray()
     */
    public function __construct(User $admin, City $city, array $changes)
    {
        parent::__construct($admin, $city, $changes);
    }

    public function action(): string
    {
        return 'city.created';
    }
}
