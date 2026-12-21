# Developer Platform and Managed Accounts

Use an existing [customer account](#connect-a-customers-existing-account) when the customer already has CloudPrint. Use [Managed Accounts](#managed-accounts) to provision an account and invite a customer to connect a computer. Both paths use the same print API once you have an installation client.

## Developer Application

Create a Developer Application, register an exact callback URL and add your RSA public key in the [Developer Portal](https://developer.cloudprint.me). Keep the matching PEM private key on the server. Load it as `$privateKeyPem` from your secret store. The following snippets assume your app has already loaded Composer’s autoloader.

```php
use CloudPrint\Client;
use CloudPrint\Permission;

$app = Client::application(
    clientId: getenv('CLOUDPRINT_APP_CLIENT_ID') ?: '',
    keyId: getenv('CLOUDPRINT_KEY_ID') ?: '',
    privateKey: $privateKeyPem,
);
$permissions = [
    Permission::PrintersRead,
    Permission::DocumentsWrite,
    Permission::PrintJobsWrite,
    Permission::PrintJobsRead,
];
```

### Use a KMS or HSM

Instead of supplying a private key, use `applicationWithSigner()` with the matching RSA public key in PEM format (at least 2048 bits). The callback receives the exact ASCII JWS signing input. Configure your provider for RS256 (RSA PKCS#1 v1.5 with SHA-256) in raw message mode and return **binary signature bytes**. If your provider accepts only digests, hash the input with SHA-256 exactly once.

```php
use CloudPrint\Client;

// $signRs256 is your provider adapter, a Closure(string): string.
$app = Client::applicationWithSigner(
    clientId: $clientId,
    keyId: $keyId,
    publicKey: $publicKeyPem,
    signer: $signRs256,
);
```

The SDK sets the key ID, issuer, subject, audience and a fresh assertion ID with a 120-second lifetime. It verifies the signature before sending the request. A signing failure raises `SigningException`. Keep provider diagnostics in your adapter and redact sensitive data.

### Connect a customer's existing account

Save a fresh random state with the signed-in customer and the pending operation. Send the browser to the returned URL.

```php
$state = bin2hex(random_bytes(32));
$url = $app->authorizationUrl($registeredRedirectUri, $state, $permissions);
```

On return, load and consume the saved state once. The helper checks the returned state in constant time. A cancelled request returns `null`.

```php
use CloudPrint\Platform\Callback;

$installationId = Callback::installation($_GET, $savedState);
if ($installationId === null) {
    return;
}

$client = $app->installation($installationId, $permissions);
$account = $client->me();
if ($account->installationId !== $installationId || $account->accountId !== $client->accessToken()->accountId) {
    throw new RuntimeException('The account does not match the approved installation.');
}
```

Verify the account and persist the approved installation ID against the correct customer. Resolve it from your own authenticated tenant mapping on later requests. Never accept an arbitrary installation ID from a browser as authority to print.

## Managed Accounts

See the [Managed Accounts guide](https://cloudprint.me/docs/developer-platform/managed-accounts/) for the full setup flow. Provide the customer's stable ID in your system. Persist the exact request, including the state and idempotency key, before sending it. The first call creates the account **and** an invitation.

Generate a new random state for each invitation, for example with `bin2hex(random_bytes(32))`. The state must contain 1–512 bytes without control characters. Keep `state`, `result` and `agent_id` out of the registered return URL. CloudPrint adds them on return as applicable.

```php
use CloudPrint\Platform\Onboarding;

$accounts = $app->managedAccounts();
$account = $accounts->create(
    externalCustomerId: $customerId,
    name: $customerName,
    onboarding: new Onboarding($registeredReturnUri, $savedState),
    idempotencyKey: $provisioningKey,
    permissions: $permissions,
);

$setupUrl = $account->onboardingUrl();
```

Open the complete invitation URL including the fragment. Treat it as a secret and never cache it. Save `relationshipId` for administration, `installationId` for printing and `agentEnrollmentId` for this setup attempt. To recover a lost response, repeat the same request. The SDK signs each call with a new assertion. If the original link has expired or the replay returns a null URL, issue a new invitation for the existing account.

For another computer, create a separate invitation with fresh state and a fresh key. To replace a pending invitation, pass its ID as `replacesEnrollmentId`.

```php
$invitations = $accounts->invitations($relationshipId);
$invite = $invitations->create(new Onboarding($registeredReturnUri, $nextState), $inviteKey, name: 'Desk');
$url = $invite->onboardingUrl();
```

On return, consume the state you stored for that invitation and check its exact `$enrollmentId` on the server. Use the `relationshipId` and enrollment ID saved with the pending invitation. An expired invitation returns `null`. A connected computer may have no printers yet. Verify the CloudPrint account before using the installation token.

```php
use CloudPrint\Platform\Callback;
use CloudPrint\Platform\InvitationStatus;

$agentId = Callback::onboarding($_GET, $savedState);
if ($agentId === null) {
    return;
}

$invitation = $accounts->invitations($relationshipId)->get($enrollmentId);
if ($invitation->status !== InvitationStatus::Claimed || $invitation->agentId !== $agentId) {
    return;
}

$account = $accounts->get($relationshipId);
if (!$account->isReadyToPrint() || $account->installationId === null) {
    return;
}

$client = $app->installation($account->installationId, [\CloudPrint\Permission::PrintersRead]);
if ($client->accessToken()->accountId !== $account->cloudPrintAccountId) {
    throw new RuntimeException('The token belongs to a different CloudPrint account.');
}
$printers = $client->printers()->list();
```
