<?php

declare(strict_types=1);

namespace Jojeringnax\Vastorg\Resources;

use Jojeringnax\Vastorg\Internal\Transport;
use Jojeringnax\Vastorg\Schema;

/**
 * @phpstan-import-type PickupQuery from Schema
 * @phpstan-import-type PickupAvailability from Schema
 * @phpstan-import-type PickupWindow from Schema
 * @phpstan-import-type Shipment from Schema
 */
final readonly class Pickups
{
    /** @internal */
    public function __construct(private Transport $transport)
    {
    }

    /**
     * @param PickupQuery $query
     * @return PickupAvailability
     */
    public function availability(array $query): array
    {
        return $this->transport->send('GET', '/pickup-availability', 'pickup_availability', query: $query)->data;
    }

    /**
     * @param PickupWindow $window
     * @return Shipment
     */
    public function book(string $id, array $window): array
    {
        return $this->transport->send('POST', Transport::shipmentPath($id) . '/pickup', 'shipment', body: $window)->data;
    }

    /**
     * @param PickupWindow $window
     * @return Shipment
     */
    public function move(string $id, array $window): array
    {
        return $this->transport->send('PUT', Transport::shipmentPath($id) . '/pickup', 'shipment', body: $window)->data;
    }

    /** @return Shipment */
    public function cancel(string $id): array
    {
        return $this->transport->send('DELETE', Transport::shipmentPath($id) . '/pickup', 'shipment')->data;
    }
}
