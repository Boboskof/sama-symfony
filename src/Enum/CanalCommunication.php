<?php

namespace App\Enum;

enum CanalCommunication: string
{
    case EMAIL = 'EMAIL';
    case TELEPHONE = 'TELEPHONE';
    case SMS = 'SMS';
}
