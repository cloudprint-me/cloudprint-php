<?php

declare(strict_types=1);

namespace CloudPrint\Printing;

enum ScaleMode: string
{
    case None = 'none';
    case Fit = 'fit';
}
