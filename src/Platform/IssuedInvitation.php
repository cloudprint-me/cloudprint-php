<?php

declare(strict_types=1);

namespace CloudPrint\Platform;

use CloudPrint\Exception\InvalidResponse;
use CloudPrint\Internal\Payload;
use DateTimeImmutable;

final readonly class IssuedInvitation
{
    private function __construct(
        public string $id,
        public DateTimeImmutable $expiresAt,
        #[\SensitiveParameter] private string $agentOnboardingUrl,
        public InvitationStatus $status,
    ) {
    }

    /** @internal */
    public static function fromPayload(Payload $data): self
    {
        $status = $data->enum('status', InvitationStatus::class);
        $url = $data->string('agent_onboarding_url');
        if ($status !== InvitationStatus::Pending || trim($url) === '') {
            throw new InvalidResponse('Expected a pending CloudPrint invitation with an onboarding URL.');
        }

        return new self(
            id: $data->string('agent_enrollment_id'),
            expiresAt: $data->date('expires_at'),
            agentOnboardingUrl: $url,
            status: $status,
        );
    }

    public function onboardingUrl(): string
    {
        return $this->agentOnboardingUrl;
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['status' => $this->status];
    }
}
