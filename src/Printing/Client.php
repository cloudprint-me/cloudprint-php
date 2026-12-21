<?php

declare(strict_types=1);

namespace CloudPrint\Printing;

use CloudPrint\AccessToken;
use CloudPrint\Internal\Api;
use CloudPrint\Internal\Tokens;
use CloudPrint\Options;

final readonly class Client extends PrintApi
{
    /** @internal */
    public function __construct(Options $options, private Tokens $tokens)
    {
        parent::__construct(new Api($options, $tokens));
    }

    public function accessToken(): AccessToken
    {
        return $this->tokens->get();
    }
}
