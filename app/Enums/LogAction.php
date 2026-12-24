<?php

namespace App\Enums;

enum LogAction: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Deleted = 'deleted';
    case Login = 'login';
    case Logout = 'logout';
    case LoginFailed = 'login_failed';
    case AccessRefused = 'access_refused';
    case DayClosed = 'day_closed';
    case DayReopened = 'day_reopened';
    case Printed = 'printed';
    case Exported = 'exported';

    public function label(): string
    {
        return __('enums.log_action.'.$this->value);
    }
}
