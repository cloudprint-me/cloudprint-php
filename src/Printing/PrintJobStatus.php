<?php

declare(strict_types=1);

namespace CloudPrint\Printing;

enum PrintJobStatus: string
{
    case Pending = 'pending';
    case Reserved = 'reserved';
    case Printing = 'printing';
    case Printed = 'printed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function isTerminal(): bool
    {
        return match ($this) {
            self::Printed, self::Failed, self::Cancelled => true,
            self::Pending, self::Reserved, self::Printing => false,
        };
    }
}
