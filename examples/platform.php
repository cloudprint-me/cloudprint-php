<?php

declare(strict_types=1);

use CloudPrint\Client;
use CloudPrint\Permission;

require __DIR__ . '/common.php';

$action = $argv[1] ?? '';
if (!in_array($action, ['installation', 'managed'], true)) {
    echo "Usage: php examples/platform.php installation|managed\n";
    exit(1);
}

runExample(static function () use ($action): void {
    $path = requiredEnv('CLOUDPRINT_PRIVATE_KEY_FILE');
    if (str_contains($path, '://') || !is_file($path) || !is_readable($path)) {
        throw new InvalidArgumentException('Choose a readable local PEM file.');
    }
    $app = Client::application(
        requiredEnv('CLOUDPRINT_APP_CLIENT_ID'),
        requiredEnv('CLOUDPRINT_KEY_ID'),
        file_get_contents($path) ?: throw new InvalidArgumentException('Cannot read the private key.'),
    );

    if ($action === 'installation') {
        $client = $app->installation(requiredEnv('CLOUDPRINT_INSTALLATION_ID'), [Permission::PrintersRead]);
        foreach ($client->printers()->all() as $printer) {
            printf("%s  %s\n", $printer->id, $printer->name);
        }
        return;
    }

    $accounts = $app->managedAccounts()->list(externalCustomerId: requiredEnv('CLOUDPRINT_CUSTOMER_ID'));
    foreach ($accounts as $account) {
        printf("%s  %s\n", $account->relationshipId, $account->status->value);
    }
});
