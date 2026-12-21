<?php

declare(strict_types=1);

namespace CloudPrint\Printing;

enum ColorMode: string
{
    case Default = 'default';
    case Monochrome = 'monochrome';
    case Color = 'color';
}
