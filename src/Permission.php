<?php

declare(strict_types=1);

namespace CloudPrint;

use InvalidArgumentException;

enum Permission: string
{
    case AgentsRead = 'agents:read';
    case PrintersRead = 'printers:read';
    case DocumentsWrite = 'documents:write';
    case PrintJobsWrite = 'print_jobs:write';
    case PrintJobsRead = 'print_jobs:read';

    /**
     * @internal
     * @param list<self> $permissions
     * @return list<string>
     */
    public static function values(array $permissions): array
    {
        if ($permissions === []) {
            throw new InvalidArgumentException('Specify at least one permission or omit the list.');
        }

        return array_values(array_unique(array_map(static fn (self $p): string => $p->value, $permissions)));
    }
}
