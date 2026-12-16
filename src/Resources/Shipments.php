<?php

declare(strict_types=1);

namespace Jojeringnax\Vastorg\Resources;

use InvalidArgumentException;
use Jojeringnax\Vastorg\ApiResponse;
use Jojeringnax\Vastorg\Internal\Transport;
use Jojeringnax\Vastorg\Schema;

/**
 * @phpstan-import-type ShipmentRequest from Schema
 * @phpstan-import-type Shipment from Schema
 * @phpstan-import-type ShipmentList from Schema
 * @phpstan-import-type ShipmentFilters from Schema
 * @phpstan-import-type Documents from Schema
 * @phpstan-import-type CancelRequest from Schema
 */
final readonly class Shipments
{
    /** @internal */
    public function __construct(private Transport $transport)
    {
    }

    /**
     * Reuse the same body, API key and idempotency key after an uncertain booking.
     *
     * @param ShipmentRequest $request
     * @return Shipment
     */
    public function book(array $request, string $idempotencyKey): array
    {
        return $this->bookWithMetadata($request, $idempotencyKey)->data;
    }

    /**
     * @param ShipmentRequest $request
     * @return ApiResponse<Shipment>
     */
    public function bookWithMetadata(array $request, string $idempotencyKey): ApiResponse
    {
        return $this->transport->send(
            'POST',
            '/shipments',
            'shipment',
            body: $request,
            idempotencyKey: $idempotencyKey,
        );
    }

    /** @return Shipment */
    public function get(string $id): array
    {
        return $this->transport->send('GET', Transport::shipmentPath($id), 'shipment')->data;
    }

    /**
     * @param ShipmentFilters $filters
     * @return ShipmentList
     */
    public function list(array $filters = []): array
    {
        if (array_key_exists('limit', $filters)) {
            self::checkLimit($filters['limit']);
        }
        return $this->transport->send('GET', '/shipments', 'list', query: $filters)->data;
    }

    private static function checkLimit(mixed $limit): void
    {
        if (is_string($limit) && preg_match('/\A[0-9]{1,3}\z/', $limit)) {
            $limit = (int) $limit;
        }
        if (!is_int($limit) || $limit < 1 || $limit > 100) {
            throw new InvalidArgumentException('Use a page limit between 1 and 100.');
        }
    }

    /** @return Documents */
    public function documents(string $id): array
    {
        return $this->transport->send('GET', Transport::shipmentPath($id) . '/documents', 'documents')->data;
    }

    /**
     * The request may still be pending. Check the returned shipment's status.
     *
     * @param CancelRequest $request
     * @return Shipment
     */
    public function requestCancellation(string $id, array $request = []): array
    {
        return $this->transport->send(
            'POST',
            Transport::shipmentPath($id) . '/cancel',
            'shipment',
            body: $request,
        )->data;
    }
}
