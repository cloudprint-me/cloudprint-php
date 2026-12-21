<?php

declare(strict_types=1);

namespace CloudPrint\Printing;

enum PrinterStatus: string
{
    case Online = 'online';
    case Offline = 'offline';
    case Unknown = 'unknown';
}
