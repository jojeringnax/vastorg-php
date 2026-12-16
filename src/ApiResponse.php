<?php

declare(strict_types=1);

namespace Jojeringnax\Vastorg;

/** @template-covariant T of array<string, mixed> */
final readonly class ApiResponse
{
    /** @param T $data */
    public function __construct(
        public array $data,
        public int $status,
        public bool $replayed,
        public ?string $location,
    ) {
    }
}
