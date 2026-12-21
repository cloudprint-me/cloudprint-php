<?php

declare(strict_types=1);

namespace CloudPrint\Platform;

use InvalidArgumentException;

final readonly class Onboarding
{
    public function __construct(public string $returnUri, public string $state)
    {
        if ($state === '' || strlen($state) > 512 || preg_match('/[\x00-\x1f\x7f]/', $state)) {
            throw new InvalidArgumentException('Onboarding state must be 1 to 512 bytes without control characters.');
        }
        if (trim($returnUri) === '') {
            throw new InvalidArgumentException('An onboarding return URI is required.');
        }
        parse_str((string) parse_url($returnUri, PHP_URL_QUERY), $parameters);
        if (array_intersect(['result', 'state', 'agent_id'], array_keys($parameters))) {
            throw new InvalidArgumentException('The return URI must not include result, state or agent_id.');
        }
    }

    /**
     * @internal
     * @return array{return_uri: string, state: string}
     */
    public function payload(): array
    {
        return ['return_uri' => $this->returnUri, 'state' => $this->state];
    }
}
