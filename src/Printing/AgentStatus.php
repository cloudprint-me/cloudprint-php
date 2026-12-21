<?php

declare(strict_types=1);

namespace CloudPrint\Printing;

enum AgentStatus: string
{
    case Online = 'online';
    case Offline = 'offline';
    case Revoked = 'revoked';
}
