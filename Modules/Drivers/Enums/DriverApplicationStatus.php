<?php

namespace Modules\Drivers\Enums;

enum DriverApplicationStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    /**
     * An active application is one not rejected: it takes its licence number and stops its applicant from applying again.
     *
     * @return list<self>
     */
    public static function active(): array
    {
        return [self::Pending, self::Approved];
    }
}
