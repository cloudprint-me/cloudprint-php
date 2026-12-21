<?php

declare(strict_types=1);

namespace CloudPrint\Printing;

enum UpdateStatus: string
{
    case UpToDate = 'up_to_date';
    case Available = 'available';
    case Required = 'required';
    case Unknown = 'unknown';
}
