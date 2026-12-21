<?php

declare(strict_types=1);

namespace CloudPrint\Printing;

enum Orientation: string
{
    case Default = 'default';
    case Portrait = 'portrait';
    case Landscape = 'landscape';
}
