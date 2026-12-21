<?php

declare(strict_types=1);

namespace CloudPrint\Printing;

enum AuthorizationMode: string
{
    case ClientCredentials = 'client_credentials';
    case AppInstallation = 'app_installation';
}
