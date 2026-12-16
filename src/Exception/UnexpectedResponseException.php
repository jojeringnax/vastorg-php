<?php

declare(strict_types=1);

namespace Jojeringnax\Vastorg\Exception;

/** The HTTP response did not contain the expected JSON envelope. */
final class UnexpectedResponseException extends VastorgException
{
    public function __construct(
        public readonly int $status,
        public readonly ?int $retryAfter,
        public readonly bool $replayed,
    ) {
        parent::__construct("Unexpected Vastorg response (HTTP $status).", $status);
    }
}
