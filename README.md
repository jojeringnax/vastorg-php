# Vastorg PHP

An unofficial, framework-independent PHP 8.3+ client for [Vastorg API v1](https://www.vastorg.com/en/docs/api/v1). Quote a shipment, book it with a caller-supplied idempotency key, retrieve tracking and document links, and manage courier pickups. Each call makes one request with the default transport.

## Install

```sh
composer require "jojeringnax/vastorg-php:^0.1"
```

The client accepts associative arrays with the field names from [Vastorg's OpenAPI specification](https://www.vastorg.com/docs/api/v1/openapi.json). See [Schema.php](src/Schema.php) for the corresponding PHPStan types. The SDK checks the response envelope and preserves new fields. Vastorg validates carrier rules and the shipment details.

## Quote and book in test mode

Request a test key from Vastorg and set `VASTORG_API_KEY` in your server environment. The key determines the mode. Test bookings produce specimen labels. A live key can create billable shipments.

Save the following PHP blocks in order in a file alongside `vendor/`. The first block only requests a quote.

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use Jojeringnax\Vastorg\Client;
use Jojeringnax\Vastorg\Exception\ApiException;

$key = getenv('VASTORG_API_KEY');
if ($key === false || !str_starts_with($key, 'vst_test_')) {
    throw new RuntimeException('This example requires a test key.');
}
$client = new Client($key);

$origin = ['country' => 'FR', 'city' => 'Épernay', 'postal_code' => '51200'];
$destination = ['country' => 'FR', 'city' => 'Paris', 'postal_code' => '75001'];
$goods = [
    'recipient_type' => 'individual',
    'items' => [['type' => 'still_red', 'bottles' => 6, 'abv' => 13.5, 'value_eur' => 120]],
    'packaging' => ['type' => 'own_cartons'],
    'insurance' => true,
];

$quote = $client->rates()->quote($goods + [
    'origin' => $origin,
    'destination' => $destination,
    'pickup_type' => 'later',
]);
foreach ($quote['options'] as $option) {
    printf("%s  %.2f EUR\n", $option['service_name'], $option['price']['total_ttc']);
}
```

A quote reserves nothing. Booking prices the shipment again. Use `max_price_ttc` to cap the total in euros. Supply the API terms version you accepted in `VASTORG_TERMS_VERSION` and a unique booking identifier in `VASTORG_BOOKING_KEY`. Check that the accepted version matches `info.x-api-terms-version` in the OpenAPI specification. Store the booking key and the exact request **before** sending. Reuse both with the same API key when retrying that booking.

```php
$terms = getenv('VASTORG_TERMS_VERSION');
$bookingKey = getenv('VASTORG_BOOKING_KEY');
if (!$terms || !$bookingKey || $quote['cheapest'] === null) {
    throw new RuntimeException('Check the terms version, booking key and service availability.');
}

$request = $goods + [
    'shipper' => $origin + [
        'name' => 'Alice Martin', 'street1' => '2 rue Exemple',
        'phone' => '+33100000000', 'email' => 'alice@example.com',
    ],
    'recipient' => $destination + [
        'name' => 'Bob Martin', 'street1' => '3 rue Exemple',
        'phone' => '+33100000001', 'email' => 'bob@example.com',
    ],
    'service' => ['mode' => 'cheapest'],
    'pickup' => ['type' => 'later'],
    'accepted_terms_version' => $terms,
    'max_price_ttc' => 100,
];

try {
    $shipment = $client->shipments()->book($request, $bookingKey);
} catch (ApiException $error) {
    if ($error->shipmentId !== null) {
        printf("Check shipment %s before retrying.\n", $error->shipmentId);
    }
    throw $error;
}

$id = $shipment['id'];
printf("%s  %s\n", $id, $shipment['status']);
if ($shipment['documents_ready']) {
    $documents = $client->shipments()->documents($id);
    $labelUrl = $documents['label'];
}
```

Use `bookWithMetadata($request, $bookingKey)` in place of `book` when you need the response headers. Its [ApiResponse](src/ApiResponse.php) exposes `data` (the shipment), `status` (HTTP status), `replayed` and `location`.

## Operations

`$id` is the shipment UUID. Use the same API key that booked it, including when you rotate credentials. All methods below return associative arrays.

| Call on `$client` | Result and inputs |
| --- | --- |
| `->rates()->quote($request)` | Service options, cheapest eligible service and unavailable carriers. |
| `->shipments()->book($request, $bookingKey)` | Shipment. Check `pickup.status` separately when requesting collection at booking. |
| `->shipments()->get($id)` | Shipment with tracking. For ongoing updates, poll about once an hour. |
| `->shipments()->list($filters)` | One page of `data`. Pass `next_cursor` as `cursor` alongside the same filters while `has_more` is true. Filters are optional and `limit` ranges from 1 to 100. |
| `->shipments()->documents($id)` | Signed PDF links. Use the exact URLs without sending the API key. They expire after an hour. Invoice and packing list may be null. |
| `->shipments()->requestCancellation($id, ['reason' => 'Order withdrawn'])` | Shipment. The reason is optional. A pending request has `cancellation.requested` set to `cancel`. Check for `status` equal to `voided` before treating it as cancelled. |
| `->pickups()->availability($query)` | Eligible dates and carrier windows. Send `carrier` and the French `postal_code` as a string. FedEx also requires `service_code` and `destination_country`. |
| `->pickups()->book($id, $window)` | Shipment after requesting collection. |
| `->pickups()->move($id, $window)` | Shipment after moving collection. If this fails, inspect the error details and retrieve the shipment to check which collection remains. |
| `->pickups()->cancel($id)` | Shipment after cancelling only the collection. |

Separate pickup calls support FedEx and DHL. Use Paris time in `$window`, for example `['date' => $availableDate, 'ready_time' => '10:00', 'close_time' => '17:00']`. Select an available date and times compatible with the carrier's window.

## Failures and retries

The client leaves retry timing and persistence to the caller. A failed booking response can still identify a shipment. For example, `fulfilment_error` means booking succeeded but the label is pending. Check the shipment before deciding how to proceed. For `documents_not_ready` without `Retry-After`, follow shipment status until `documents_ready` becomes true. Follow [Vastorg's integration guide](https://www.vastorg.com/docs/api/v1/vastorg-api-v1-guide.pdf) for code-specific recovery rules and time limits.

Catch `Jojeringnax\Vastorg\Exception\VastorgException` for all SDK request failures or handle its subclasses individually.

| Exception | What to inspect |
| --- | --- |
| `ApiException` | `status`, `errorCode`, `field`, `details`, `shipmentId` and `replayed`. Use `errorMessage` for human-readable context. Treat it and `details` as sensitive. |
| `UnexpectedResponseException` | The status or JSON envelope was unexpected. Inspect `status` and `replayed`. |
| `TransportException` | Sending the request or reading the response failed. The outcome of a write may be unknown. |

The first two exceptions provide `retryAfter` in seconds when the server sends a numeric `Retry-After` header. Local input errors such as a malformed shipment ID or a JSON body larger than 64 KiB raise PHP's `InvalidArgumentException` before sending.

## HTTP configuration and tests

Guzzle defaults to a five-second connect timeout and a 60-second total timeout in this client. To customize networking or run offline tests, pass a trusted PSR-18 implementation as `new Client($key, $httpClient)`. Keep redirects and automatic retries disabled and exclude authorization headers and signed URLs from logs.

From a source checkout, run `composer install` and `composer check` to run PHPUnit against a mock transport and PHPStan at its highest level. These checks use no Vastorg credentials.
