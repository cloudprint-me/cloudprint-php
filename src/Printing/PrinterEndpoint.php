<?php

declare(strict_types=1);

namespace CloudPrint\Printing;

use CloudPrint\Internal\Payload;

final readonly class PrinterEndpoint
{
    private function __construct(
        public bool $systemPrintAvailable,
        public bool $rawPassthroughAvailable,
        public ?string $configurationIssue,
        public ?string $os,
        public ?string $driverName,
        public ?string $portName,
        public ?string $printProcessor,
        public ?string $dataType,
        public ?string $connectionType,
        public ?string $defaultMediaProfileId,
        public ?MediaProfile $defaultMediaProfile,
    ) {
    }

    /** @internal */
    public static function fromPayload(Payload $data): self
    {
        return new self(
            systemPrintAvailable: $data->bool('system_print_available'),
            rawPassthroughAvailable: $data->bool('raw_passthrough_available'),
            configurationIssue: $data->has('configuration_issue') ? $data->string('configuration_issue') : null,
            os: $data->has('os') ? $data->string('os') : null,
            driverName: $data->has('driver_name') ? $data->string('driver_name') : null,
            portName: $data->has('port_name') ? $data->string('port_name') : null,
            printProcessor: $data->has('print_processor') ? $data->string('print_processor') : null,
            dataType: $data->has('data_type') ? $data->string('data_type') : null,
            connectionType: $data->has('connection_type') ? $data->string('connection_type') : null,
            defaultMediaProfileId: $data->has('default_media_profile_id')
                ? $data->string('default_media_profile_id')
                : null,
            defaultMediaProfile: $data->has('default_media_profile')
                ? MediaProfile::fromPayload($data->nested('default_media_profile'))
                : null,
        );
    }
}
