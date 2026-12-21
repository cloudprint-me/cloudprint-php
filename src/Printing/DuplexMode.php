<?php

declare(strict_types=1);

namespace CloudPrint\Printing;

enum DuplexMode: string
{
    case Default = 'default';
    case Simplex = 'simplex';
    case DuplexLongEdge = 'duplex_long_edge';
    case DuplexShortEdge = 'duplex_short_edge';
}
