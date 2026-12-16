<?php

declare(strict_types=1);

namespace Jojeringnax\Vastorg\Resources;

use Jojeringnax\Vastorg\Internal\Transport;
use Jojeringnax\Vastorg\Schema;

/**
 * @phpstan-import-type RateRequest from Schema
 * @phpstan-import-type Quote from Schema
 */
final readonly class Rates
{
    /** @internal */
    public function __construct(private Transport $transport)
    {
    }

    /**
     * @param RateRequest $request
     * @return Quote
     */
    public function quote(array $request): array
    {
        return $this->transport->send('POST', '/rates', 'quote', body: $request)->data;
    }
}
