<?php

declare(strict_types=1);

namespace CloudPrint\Printing;

enum DocumentFormat: string
{
    case Pdf = 'pdf';
    case Raw = 'raw';
}
