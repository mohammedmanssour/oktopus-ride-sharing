<?php

namespace Modules\Users\Enums;

/**
 * The client a credential was issued for (ADR 0001).
 */
enum Channel: string
{
    case UserApp = 'user-app';
    case AdminPanel = 'admin-panel';
    case DriverApp = 'driver-app';
}
