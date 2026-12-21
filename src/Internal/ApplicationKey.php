<?php

declare(strict_types=1);

namespace CloudPrint\Internal;

use Closure;
use CloudPrint\Exception\SigningException;
use Firebase\JWT\JWT;
use InvalidArgumentException;
use OpenSSLAsymmetricKey;
use Throwable;

/** @internal */
final readonly class ApplicationKey
{
    private OpenSSLAsymmetricKey $key;
    public string $fingerprint;

    /** @param (Closure(string): string)|null $signer */
    public function __construct(
        public string $clientId,
        private string $keyId,
        #[\SensitiveParameter] string $pem,
        #[\SensitiveParameter] private ?Closure $signer = null,
    ) {
        if (trim($clientId) === '' || trim($keyId) === '') {
            throw new InvalidArgumentException('Developer Application client ID and key ID are required.');
        }
        $pem = trim($pem);
        $key = false;
        if (str_starts_with($pem, '-----BEGIN ')) {
            $key = $signer === null ? openssl_pkey_get_private($pem) : openssl_pkey_get_public($pem);
        }
        $details = $key ? openssl_pkey_get_details($key) : false;
        if (
            !$key || !$details || $details['type'] !== OPENSSL_KEYTYPE_RSA
            || $details['bits'] < 2048 || !is_string($details['key'])
        ) {
            $type = $signer === null ? 'private' : 'public';
            throw new InvalidArgumentException("Expected an RSA $type key in PEM format (at least 2048 bits).");
        }
        $this->key = $key;
        $fingerprint = hash('sha256', $keyId . "\0" . $details['key']);
        $this->fingerprint = $signer === null ? $fingerprint : 'external:' . $fingerprint;
    }

    public function sign(string $audience): string
    {
        $now = time();

        $claims = [
            'iss' => $this->clientId,
            'sub' => $this->clientId,
            'aud' => $audience,
            'iat' => $now,
            'exp' => $now + 120,
            'jti' => bin2hex(random_bytes(16)),
        ];
        try {
            if ($this->signer === null) {
                return JWT::encode($claims, $this->key, 'RS256', $this->keyId);
            }

            $header = ['typ' => 'JWT', 'alg' => 'RS256', 'kid' => $this->keyId];
            $input = JWT::urlsafeB64Encode(JWT::jsonEncode($header))
                . '.' . JWT::urlsafeB64Encode(JWT::jsonEncode($claims));
            // A callback accepting its argument by reference must not alter the verified input.
            $message = $input;
            $signature = ($this->signer)($message);
            if (
                openssl_verify($input, $signature, $this->key, OPENSSL_ALGO_SHA256) === 1
                && time() < $claims['exp']
            ) {
                return $input . '.' . JWT::urlsafeB64Encode($signature);
            }
        } catch (Throwable) {
            // Provider errors can contain credentials or the complete signing input.
        }

        throw new SigningException('Could not sign the application assertion. Check the key and signer.');
    }

    /** @return array{clientId: string} */
    public function __debugInfo(): array
    {
        return ['clientId' => $this->clientId];
    }
}
