<?php

declare(strict_types=1);

namespace CloudPrint\Platform;

use CloudPrint\Internal\Payload;
use DateTimeImmutable;

final readonly class ManagedAccount
{
    private function __construct(
        public string $relationshipId,
        public string $developerAccountId,
        public string $cloudPrintAccountId,
        public string $externalCustomerId,
        public string $name,
        public string $applicationId,
        public ?string $installationId,
        public ?string $agentEnrollmentId,
        public ?DateTimeImmutable $agentOnboardingExpiresAt,
        #[\SensitiveParameter] private ?string $agentOnboardingUrl,
        public OnboardingStatus $onboardingStatus,
        public AccountStatus $status,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?AccountHealth $health,
    ) {
    }

    /** @internal */
    public static function fromPayload(Payload $data): self
    {
        return new self(
            relationshipId: $data->string('relationship_id'),
            developerAccountId: $data->string('developer_account_id'),
            cloudPrintAccountId: $data->string('cloudprint_account_id'),
            externalCustomerId: $data->string('external_customer_id'),
            name: $data->string('name'),
            applicationId: $data->string('application_id'),
            installationId: $data->has('installation_id') ? $data->string('installation_id') : null,
            agentEnrollmentId: $data->has('agent_enrollment_id') ? $data->string('agent_enrollment_id') : null,
            agentOnboardingExpiresAt: $data->has('agent_onboarding_expires_at')
                ? $data->date('agent_onboarding_expires_at')
                : null,
            agentOnboardingUrl: $data->has('agent_onboarding_url') ? $data->string('agent_onboarding_url') : null,
            onboardingStatus: $data->enum('onboarding_status', OnboardingStatus::class),
            status: $data->enum('status', AccountStatus::class),
            createdAt: $data->date('created_at'),
            updatedAt: $data->date('updated_at'),
            health: $data->has('health') ? AccountHealth::fromPayload($data->nested('health')) : null,
        );
    }

    public function onboardingUrl(): ?string
    {
        return $this->agentOnboardingUrl;
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['status' => $this->status];
    }

    public function isReadyToPrint(): bool
    {
        return $this->status === AccountStatus::Active
            && $this->health !== null
            && $this->health->onlineAgentCount > 0
            && $this->health->onlinePrinterCount > 0;
    }
}
