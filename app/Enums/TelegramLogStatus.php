<?php

namespace App\Enums;

enum TelegramLogStatus: string
{
    case Pending = 'PENDING';
    case Sending = 'SENDING';
    case Sent = 'SENT';
    case Failed = 'FAILED';
}
