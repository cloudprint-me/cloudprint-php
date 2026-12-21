<?php

declare(strict_types=1);

namespace CloudPrint\Platform;

use CloudPrint\Internal\Api;
use CloudPrint\Page;

final readonly class Invitations
{
    /** @internal */
    public function __construct(private Api $api, private string $path)
    {
    }

    public function create(
        Onboarding $onboarding,
        string $idempotencyKey,
        ?string $name = null,
        ?string $replacesEnrollmentId = null,
    ): IssuedInvitation {
        $body = array_filter([
            'agent_onboarding' => $onboarding->payload(),
            'name' => $name,
            'replaces_enrollment_id' => $replacesEnrollmentId,
        ], static fn ($value) => $value !== null);

        return IssuedInvitation::fromPayload($this->api->post($this->path, $body, $idempotencyKey));
    }

    /** @return \Generator<int, Invitation> */
    public function all(?int $limit = null): \Generator
    {
        return Page::iterate(fn (?string $cursor): Page => $this->list($limit, $cursor));
    }

    /** @return Page<Invitation> */
    public function list(?int $limit = null, ?string $cursor = null): Page
    {
        $response = $this->api->get($this->path, ['limit' => $limit, 'cursor' => $cursor]);

        return Page::fromPayload($response, 'data', Invitation::fromPayload(...));
    }

    public function get(string $enrollmentId): Invitation
    {
        return Invitation::fromPayload($this->api->get($this->path . '/' . Api::segment($enrollmentId)));
    }

    public function revoke(string $enrollmentId): void
    {
        $this->api->delete($this->path . '/' . Api::segment($enrollmentId));
    }
}
