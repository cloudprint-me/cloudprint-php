<?php

declare(strict_types=1);

namespace CloudPrint\Platform;

enum AccountStatus: string
{
    case Provisioning = 'provisioning';
    case Active = 'active';
    case Suspended = 'suspended';
    case Closed = 'closed';
}
