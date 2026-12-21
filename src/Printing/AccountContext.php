<?php

declare(strict_types=1);

namespace CloudPrint\Printing;

use CloudPrint\Exception\InvalidResponse;
use CloudPrint\Internal\Payload;

final readonly class AccountContext
{
    /**
     * @param list<string> $scopes
     * @param list<string> $permissions
     */
    private function __construct(
        public string $accountId,
        public string $accountName,
        public ?string $clientAppId,
        public ?string $clientAppName,
        public ?string $applicationId,
        public ?string $applicationName,
        public AuthorizationMode $authorizationMode,
        public ?string $installationId,
        public array $scopes,
        public array $permissions,
    ) {
    }

    /** @internal */
    public static function fromPayload(Payload $data): self
    {
        $mode = $data->enum('authorization_mode', AuthorizationMode::class);
        $installed = $mode === AuthorizationMode::AppInstallation;
        $installationId = $data->nullableString('installation_id');
        if ($installed ? trim($installationId ?? '') === '' : $installationId !== null) {
            throw new InvalidResponse('CloudPrint installation ID does not match the authorization mode.');
        }

        return new self(
            accountId: $data->string('account_id'),
            accountName: $data->string('account_name'),
            clientAppId: $installed ? null : $data->nullableString('client_app_id'),
            clientAppName: $installed ? null : $data->nullableString('client_app_name'),
            applicationId: $installed ? $data->nullableString('application_id') : null,
            applicationName: $installed ? $data->nullableString('application_name') : null,
            authorizationMode: $mode,
            installationId: $installationId,
            scopes: $installed ? [] : $data->strings('scopes'),
            permissions: $installed ? $data->strings('permissions') : [],
        );
    }
}
