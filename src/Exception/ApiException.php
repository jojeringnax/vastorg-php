<?php

declare(strict_types=1);

namespace Jojeringnax\Vastorg\Exception;

final class ApiException extends VastorgException
{
    public readonly ?string $shipmentId;

    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        public readonly string $errorMessage,
        public readonly ?string $field,
        public readonly mixed $details,
        public readonly ?int $retryAfter,
        public readonly bool $replayed,
    ) {
        $this->shipmentId = is_array($details) && is_string($details['shipment_id'] ?? null)
            ? $details['shipment_id']
            : null;
        // Keep provider messages and details out of routine exception logs.
        parent::__construct("Vastorg returned an API error (HTTP $status).", $status);
    }
}
