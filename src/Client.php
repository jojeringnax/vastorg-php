<?php

declare(strict_types=1);

namespace Jojeringnax\Vastorg;

use GuzzleHttp\Client as Guzzle;
use Jojeringnax\Vastorg\Internal\Transport;
use Jojeringnax\Vastorg\Resources\Pickups;
use Jojeringnax\Vastorg\Resources\Rates;
use Jojeringnax\Vastorg\Resources\Shipments;
use Psr\Http\Client\ClientInterface;
use SensitiveParameter;

final readonly class Client
{
    private Rates $rates;
    private Shipments $shipments;
    private Pickups $pickups;

    public function __construct(#[SensitiveParameter] string $apiKey, ?ClientInterface $httpClient = null)
    {
        $transport = new Transport($apiKey, $httpClient ?? new Guzzle([
            'connect_timeout' => 5.0,
            'timeout' => 60.0,
            'allow_redirects' => false,
        ]));
        $this->rates = new Rates($transport);
        $this->shipments = new Shipments($transport);
        $this->pickups = new Pickups($transport);
    }

    public function rates(): Rates
    {
        return $this->rates;
    }

    public function shipments(): Shipments
    {
        return $this->shipments;
    }

    public function pickups(): Pickups
    {
        return $this->pickups;
    }
}
