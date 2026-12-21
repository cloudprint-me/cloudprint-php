<?php

declare(strict_types=1);

namespace CloudPrint\Printing;

enum PrintIntent: string
{
    case Document = 'document';
    case ShippingLabel = 'shipping_label';
    case ProductLabel = 'product_label';
    case Invoice = 'invoice';
    case PackingSlip = 'packing_slip';
    case A4Document = 'a4_document';
    case Receipt = 'receipt';
}
