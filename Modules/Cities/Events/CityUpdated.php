<?php

namespace Modules\Cities\Events;

use Modules\Cities\Models\City;
use Modules\Shared\Events\AdminAction;
use Modules\Users\Models\User;

/**
 * An admin changed a city's name or tariff through the admin panel. A change that makes a new tariff is still one city change.
 */
class CityUpdated extends AdminAction
{
    /**
     * @param  User  $admin  the admin who changed the city
     * @param  City  $city  the changed city
     * @param  array<string, mixed>  $changes  the city's audit values after the change, see City::toAuditableArray()
     * @param  array<string, mixed>  $original  the city's audit values before the change
     */
    public function __construct(User $admin, City $city, array $changes, array $original)
    {
        parent::__construct($admin, $city, $changes, $original);
    }

    public function action(): string
    {
        return 'city.updated';
    }
}
