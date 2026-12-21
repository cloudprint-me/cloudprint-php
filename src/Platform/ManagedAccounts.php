<?php

declare(strict_types=1);

namespace CloudPrint\Platform;

use CloudPrint\Internal\Api;
use CloudPrint\Page;
use CloudPrint\Permission;
use InvalidArgumentException;

final readonly class ManagedAccounts
{
    private const PATH = '/partner-api/v1/accounts';

    /** @internal */
    public function __construct(private Api $api)
    {
    }

    /** @param list<Permission>|null $permissions */
    public function create(
        string $externalCustomerId,
        string $name,
        Onboarding $onboarding,
        string $idempotencyKey,
        ?array $permissions = null,
    ): ManagedAccount {
        $body = [
            'external_customer_id' => $externalCustomerId,
            'name' => $name,
            'agent_onboarding' => $onboarding->payload(),
        ];
        if ($permissions !== null) {
            $body['permissions'] = Permission::values($permissions);
        }

        return ManagedAccount::fromPayload($this->api->post(self::PATH, $body, $idempotencyKey));
    }

    /** @return \Generator<int, ManagedAccount> */
    public function all(?int $limit = null): \Generator
    {
        return Page::iterate(fn (?string $cursor): Page => $this->list($limit, $cursor));
    }

    /** @return Page<ManagedAccount> */
    public function list(
        ?int $limit = null,
        ?string $cursor = null,
        ?string $externalCustomerId = null,
    ): Page {
        if ($externalCustomerId !== null && $cursor !== null) {
            throw new InvalidArgumentException('Customer lookup does not accept a cursor.');
        }

        return Page::fromPayload($this->api->get(self::PATH, [
            'limit' => $limit,
            'cursor' => $cursor,
            'external_customer_id' => $externalCustomerId,
        ]), 'data', ManagedAccount::fromPayload(...));
    }

    public function get(string $relationshipId): ManagedAccount
    {
        return ManagedAccount::fromPayload($this->api->get($this->path($relationshipId)));
    }

    public function invitations(string $relationshipId): Invitations
    {
        return new Invitations($this->api, $this->path($relationshipId) . '/agent-enrollments');
    }

    public function agents(string $relationshipId): ManagedAgents
    {
        return new ManagedAgents($this->api, $this->path($relationshipId) . '/agents');
    }

    public function suspend(string $relationshipId): ManagedAccount
    {
        return ManagedAccount::fromPayload($this->api->post($this->path($relationshipId) . '/suspend'));
    }

    public function resume(string $relationshipId): ManagedAccount
    {
        return ManagedAccount::fromPayload($this->api->post($this->path($relationshipId) . '/resume'));
    }

    public function close(string $relationshipId): ManagedAccount
    {
        return ManagedAccount::fromPayload($this->api->post($this->path($relationshipId) . '/close'));
    }

    private function path(string $relationshipId): string
    {
        return self::PATH . '/' . Api::segment($relationshipId);
    }
}
