<?php

declare(strict_types=1);

namespace Jojeringnax\Vastorg\Tests;

use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use InvalidArgumentException;
use Jojeringnax\Vastorg\Client;
use Jojeringnax\Vastorg\Exception\ApiException;
use Jojeringnax\Vastorg\Exception\TransportException;
use Jojeringnax\Vastorg\Exception\UnexpectedResponseException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

final class ClientTest extends TestCase
{
    private const string ID = '3bfe02b1-5472-418f-be46-cd22fc6c2881';
    private const string KEY = 'vst_test_example';
    private const string BASE = 'https://www.vastorg.com/api/v1';
    private const array SHIPMENT = ['object' => 'shipment', 'id' => self::ID, 'status' => 'label_created'];
    private const array WINDOW = ['date' => '2027-01-15', 'ready_time' => '10:00', 'close_time' => '17:00'];
    private const array GOODS = [
        'recipient_type' => 'individual',
        'items' => [['type' => 'still_red', 'bottles' => 6, 'abv' => 13.5, 'value_eur' => 120]],
        'packaging' => ['type' => 'own_cartons'],
        'insurance' => true,
    ];
    private const array QUOTE = self::GOODS + [
        'origin' => ['country' => 'FR', 'city' => 'Épernay'],
        'destination' => ['country' => 'FR', 'city' => 'Paris'],
    ];
    private const array BOOKING = self::GOODS + [
        'shipper' => [
            'name' => 'Alice', 'street1' => '2 rue Exemple', 'city' => 'Épernay', 'country' => 'FR',
            'postal_code' => '51200', 'phone' => '+33100000000', 'email' => 'alice@example.com',
        ],
        'recipient' => [
            'name' => 'Bob', 'street1' => '3 rue Exemple', 'city' => 'Paris', 'country' => 'FR',
            'postal_code' => '75001', 'phone' => '+33100000001', 'email' => 'bob@example.com',
        ],
        'service' => ['mode' => 'cheapest'],
        'pickup' => ['type' => 'later'],
        'accepted_terms_version' => '2026-10',
    ];

    private MockHandler $responses;
    private Client $client;
    private array $history = [];

    protected function setUp(): void
    {
        $this->responses = new MockHandler();
        $stack = HandlerStack::create($this->responses);
        $stack->push(Middleware::history($this->history));
        $this->client = new Client(self::KEY, new Guzzle(['handler' => $stack]));
    }

    private function queue(array $data, int $status = 200, array $headers = []): void
    {
        $this->responses->append(new Response($status, $headers, json_encode($data, JSON_THROW_ON_ERROR)));
    }

    private function assertSent(int $i, string $method, string $path, ?array $data = null): RequestInterface
    {
        $request = $this->history[$i]['request'];
        self::assertSame($method, $request->getMethod());
        self::assertSame(self::BASE . $path, (string) $request->getUri());
        self::assertSame('Bearer ' . self::KEY, $request->getHeaderLine('Authorization'));
        self::assertSame('application/json', $request->getHeaderLine('Accept'));
        if ($method !== 'POST' || $path !== '/shipments') {
            self::assertFalse($request->hasHeader('Idempotency-Key'));
        }
        if ($data === null) {
            self::assertSame('', (string) $request->getBody());
            self::assertFalse($request->hasHeader('Content-Type'));
        } else {
            self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
            self::assertSame($data, json_decode((string) $request->getBody(), true, flags: JSON_THROW_ON_ERROR));
        }
        return $request;
    }

    public function testQuoteKeepsUnknownFieldsAndEmptyOptions(): void
    {
        $response = ['object' => 'quote', 'options' => [], 'cheapest' => null, 'extra' => ['a' => 1]];
        $this->queue($response);
        self::assertSame($response, $this->client->rates()->quote(self::QUOTE));
        $this->assertSent(0, 'POST', '/rates', self::QUOTE);
    }

    public function testCallerControlsBookingRetriesAndCanReadReplayHeaders(): void
    {
        $location = '/api/v1/shipments/' . self::ID;
        $this->queue(self::SHIPMENT, 201);
        $this->queue(self::SHIPMENT, 201, ['Location' => $location, 'Idempotent-Replayed' => 'true']);
        $shipments = $this->client->shipments();
        self::assertSame(self::SHIPMENT, $shipments->book(self::BOOKING, 'order-42'));
        $result = $shipments->bookWithMetadata(self::BOOKING, 'order-42');
        self::assertSame(self::SHIPMENT, $result->data);
        self::assertSame(201, $result->status);
        self::assertTrue($result->replayed);
        self::assertSame($location, $result->location);
        foreach ([0, 1] as $i) {
            $request = $this->assertSent($i, 'POST', '/shipments', self::BOOKING);
            self::assertSame('order-42', $request->getHeaderLine('Idempotency-Key'));
        }
    }

    public function testListIsOnePageAndEncodesTimeZoneAndCursor(): void
    {
        $page = ['object' => 'list', 'data' => [self::SHIPMENT], 'has_more' => true, 'next_cursor' => 'a+b/c='];
        $this->queue($page);
        $this->queue(['object' => 'list', 'data' => [], 'has_more' => false, 'next_cursor' => null]);
        $shipments = $this->client->shipments();
        self::assertSame($page, $shipments->list(['limit' => 10, 'created_after' => '2026-12-01T10:00:00+01:00']));
        self::assertCount(1, $this->history);
        $this->assertSent(0, 'GET', '/shipments?limit=10&created_after=2026-12-01T10%3A00%3A00%2B01%3A00');
        self::assertFalse($shipments->list(['cursor' => $page['next_cursor']])['has_more']);
        $this->assertSent(1, 'GET', '/shipments?cursor=a%2Bb%2Fc%3D');
    }

    public function testShipmentAndSignedLinksKeepProviderData(): void
    {
        $shipment = ['status' => 'future_value'] + self::SHIPMENT;
        $documents = [
            'object' => 'documents', 'shipment_id' => self::ID, 'commercial_invoice' => null,
            'label' => 'https://example.com/label?token=a%2Bb', 'packing_list' => null,
        ];
        $this->queue($shipment);
        $this->queue($documents);
        self::assertSame($shipment, $this->client->shipments()->get(self::ID));
        self::assertSame($documents, $this->client->shipments()->documents(self::ID));
        $this->assertSent(0, 'GET', '/shipments/' . self::ID);
        $this->assertSent(1, 'GET', '/shipments/' . self::ID . '/documents');
        self::assertCount(2, $this->history);
    }

    public function testCancellationCanRemainPendingAndSendsEmptyJsonObjectByDefault(): void
    {
        $pending = self::SHIPMENT + ['cancellation' => ['requested' => 'cancel']];
        $this->queue($pending, 202);
        $this->queue($pending, 202);
        $shipments = $this->client->shipments();
        self::assertSame($pending, $shipments->requestCancellation(self::ID));
        $path = '/shipments/' . self::ID . '/cancel';
        self::assertSame('{}', (string) $this->assertSent(0, 'POST', $path, [])->getBody());
        $shipments->requestCancellation(self::ID, ['reason' => 'Order withdrawn']);
        $this->assertSent(1, 'POST', $path, ['reason' => 'Order withdrawn']);
    }

    public function testPickupWorkflowUsesDistinctHttpMethods(): void
    {
        $availability = ['object' => 'pickup_availability', 'dates' => [self::WINDOW['date']]];
        $this->queue($availability);
        $pickups = $this->client->pickups();
        self::assertSame($availability, $pickups->availability(['carrier' => 'dhl', 'postal_code' => '01000']));
        $this->assertSent(0, 'GET', '/pickup-availability?carrier=dhl&postal_code=01000');
        foreach (['scheduled', 'scheduled', 'cancelled'] as $status) {
            $this->queue(self::SHIPMENT + ['pickup' => ['status' => $status]]);
        }
        $later = ['ready_time' => '11:00'] + self::WINDOW;
        self::assertSame('scheduled', $pickups->book(self::ID, self::WINDOW)['pickup']['status']);
        self::assertSame('scheduled', $pickups->move(self::ID, $later)['pickup']['status']);
        self::assertSame('cancelled', $pickups->cancel(self::ID)['pickup']['status']);
        $path = '/shipments/' . self::ID . '/pickup';
        $this->assertSent(1, 'POST', $path, self::WINDOW);
        $this->assertSent(2, 'PUT', $path, $later);
        $this->assertSent(3, 'DELETE', $path);
    }

    public function testApiErrorHasRecoveryMetadataAndDoesNotTriggerAutomaticRetry(): void
    {
        $details = ['shipment_id' => self::ID, 'ref' => 'sample'];
        $this->queue(['error' => [
            'code' => 'future_code', 'message' => 'Try later', 'details' => $details, 'field' => 'items[0].abv',
        ]], 429, ['Retry-After' => '5', 'Idempotent-Replayed' => 'true']);
        try {
            $this->client->shipments()->book(self::BOOKING, 'order-42');
            self::fail('Expected an API exception.');
        } catch (ApiException $error) {
            self::assertSame(429, $error->status);
            self::assertSame('future_code', $error->errorCode);
            self::assertSame('Try later', $error->errorMessage);
            self::assertSame($details, $error->details);
            self::assertSame(self::ID, $error->shipmentId);
            self::assertSame('items[0].abv', $error->field);
            self::assertSame(5, $error->retryAfter);
            self::assertTrue($error->replayed);
            self::assertCount(1, $this->history);
        }
    }

    public function testApiErrorsRedactEchoedCredentials(): void
    {
        $this->queue(['error' => [
            'code' => 'unexpected ' . self::KEY, 'message' => self::KEY, 'field' => self::KEY,
            'details' => [self::KEY => [42, self::KEY]],
        ]], 401);
        try {
            $this->client->shipments()->get(self::ID);
            self::fail('Expected an API exception.');
        } catch (ApiException $error) {
            self::assertStringNotContainsString(self::KEY, json_encode($error, JSON_THROW_ON_ERROR));
            self::assertStringNotContainsString('unexpected', $error->getMessage());
            self::assertSame(['[REDACTED]' => [42, '[REDACTED]']], $error->details);
        }
    }

    public function testTransportFailureDoesNotExposeAuthorizedRequest(): void
    {
        $this->responses->append(new ConnectException(self::KEY, new Request('POST', self::BASE)));
        try {
            $this->client->shipments()->book(self::BOOKING, 'order-42');
            self::fail('Expected a transport exception.');
        } catch (TransportException $error) {
            self::assertNull($error->getPrevious());
            self::assertStringNotContainsString(self::KEY, (string) $error);
            self::assertCount(1, $this->history);
        }
    }

    public static function badResponses(): iterable
    {
        yield 'redirect' => [302, ''];
        yield 'gateway' => [503, '<html>gateway</html>'];
        yield 'bad JSON' => [200, '{'];
        yield 'missing message' => [400, '{"error":{"code":"invalid_request"}}'];
        yield 'missing cursor' => [200, '{"object":"list","data":[],"has_more":false}'];
        yield 'bad item' => [200, '{"object":"list","data":[{}],"has_more":false,"next_cursor":null}'];
        yield 'wrong resource' => [200, '{"object":"shipment","id":"abc"}'];
    }

    #[DataProvider('badResponses')]
    public function testUnexpectedResponses(int $status, string $body): void
    {
        $this->responses->append(new Response($status, ['Retry-After' => '0', 'Location' => 'https://example.org'], $body));
        try {
            $this->client->shipments()->list();
            self::fail('Expected a protocol error.');
        } catch (UnexpectedResponseException $error) {
            self::assertSame($status, $error->status);
            self::assertSame(0, $error->retryAfter);
            self::assertCount(1, $this->history);
        }
    }

    public static function invalidInput(): iterable
    {
        yield 'empty API key' => [fn () => new Client('')];
        yield 'unsafe API key' => [fn () => new Client("foo\nbar")];
        yield 'missing idempotency key' => [fn (Client $c) => $c->shipments()->book(self::BOOKING, '')];
        yield 'unsafe idempotency key' => [fn (Client $c) => $c->shipments()->book(self::BOOKING, "foo\r\nbar")];
        yield 'oversized idempotency key' => [fn (Client $c) => $c->shipments()->book(self::BOOKING, str_repeat('x', 256))];
        yield 'shipment reference' => [fn (Client $c) => $c->shipments()->get('VAS-T-2026-001')];
        yield 'unsafe path' => [fn (Client $c) => $c->pickups()->cancel('../')];
        yield 'limit' => [fn (Client $c) => $c->shipments()->list(['limit' => 101])];
        yield 'non-number' => [fn (Client $c) => $c->rates()->quote(['value' => INF])];
        yield 'list' => [fn (Client $c) => $c->rates()->quote([self::QUOTE])];
        yield 'size in bytes' => [fn (Client $c) => $c->rates()->quote(['value' => str_repeat('é', 32768)])];
    }

    #[DataProvider('invalidInput')]
    public function testInvalidInputFailsBeforeSending(callable $attempt): void
    {
        $this->expectException(InvalidArgumentException::class);
        $attempt($this->client);
    }
}
