<?php

declare(strict_types=1);

namespace CloudPrint\Platform;

use CloudPrint\Internal\Payload;
use DateTimeImmutable;

final readonly class Invitation
{
    private function __construct(
        public string $id,
        public string $name,
        public InvitationStatus $status,
        public DateTimeImmutable $expiresAt,
        public DateTimeImmutable $createdAt,
        public ?string $agentId,
        public ?DateTimeImmutable $claimedAt,
        public ?DateTimeImmutable $revokedAt,
    ) {
    }

    /** @internal */
    public static function fromPayload(Payload $data): self
    {
        return new self(
            id: $data->string('agent_enrollment_id'),
            name: $data->string('name'),
            status: $data->enum('status', InvitationStatus::class),
            expiresAt: $data->date('expires_at'),
            createdAt: $data->date('created_at'),
            agentId: $data->has('agent_id') ? $data->string('agent_id') : null,
            claimedAt: $data->has('claimed_at') ? $data->date('claimed_at') : null,
            revokedAt: $data->has('revoked_at') ? $data->date('revoked_at') : null,
        );
    }
}
