<?php

declare(strict_types=1);

namespace CloudPrint\Printing;

enum RawLanguage: string
{
    case Tspl = 'tspl';
    case Zpl = 'zpl';
    case Cpcl = 'cpcl';
    case Escpos = 'escpos';
}
