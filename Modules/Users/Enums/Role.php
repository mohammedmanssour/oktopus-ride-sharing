<?php

namespace Modules\Users\Enums;

enum Role: string
{
    case Rider = 'rider';
    case Driver = 'driver';
    case Admin = 'admin';
}
