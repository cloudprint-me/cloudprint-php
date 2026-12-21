<?php

declare(strict_types=1);

namespace CloudPrint\Platform;

enum InvitationStatus: string
{
    case Pending = 'pending';
    case Claimed = 'claimed';
    case Expired = 'expired';
    case Revoked = 'revoked';
}
