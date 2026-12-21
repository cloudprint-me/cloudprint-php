<?php

declare(strict_types=1);

namespace CloudPrint\Platform;

enum OnboardingStatus: string
{
    case Provisioning = 'provisioning';
    case WaitingForAgent = 'waiting_for_agent';
    case Ready = 'ready';
    case Failed = 'failed';
}
