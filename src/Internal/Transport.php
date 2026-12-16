<?php

declare(strict_types=1);

namespace Jojeringnax\Vastorg\Internal;

use GuzzleHttp\Psr7\Request;
use InvalidArgumentException;
use Jojeringnax\Vastorg\ApiResponse;
use Jojeringnax\Vastorg\Exception\ApiException;
use Jojeringnax\Vastorg\Exception\TransportException;
use Jojeringnax\Vastorg\Exception\UnexpectedResponseException;
use Jojeringnax\Vastorg\Schema;
use JsonException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use RuntimeException;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * @internal
 * @phpstan-import-type Responses from Schema
 */
final readonly class Transport
{
    private const string BASE_URL = 'https://www.vastorg.com/api/v1';
    private const int MAX_BODY_BYTES = 65536;

    private SensitiveParameterValue $apiKey;

    public function __construct(#[SensitiveParameter] string $apiKey, private ClientInterface $httpClient)
    {
        if (!preg_match('/\A[!-~]+\z/', $apiKey)) {
            throw new InvalidArgumentException('Provide a nonempty API key without whitespace or control characters.');
        }
        $this->apiKey = new SensitiveParameterValue($apiKey);
    }

    public static function shipmentPath(string $id): string
    {
        if (!preg_match('/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/i', $id)) {
            throw new InvalidArgumentException('Use the Vastorg shipment UUID.');
        }
        return '/shipments/' . $id;
    }

    /**
     * @template K of key-of<Responses>
     * @param K $object
     * @param array<string, mixed>|null $body
     * @param array<string, string|int> $query
     * @return ApiResponse<Responses[K]>
     */
    public function send(
        string $method,
        string $path,
        string $object,
        ?array $body = null,
        array $query = [],
        ?string $idempotencyKey = null,
    ): ApiResponse {
        $headers = ['Accept' => 'application/json'];
        if ($idempotencyKey !== null) {
            if (!preg_match('/\A[!-~]{1,255}\z/', $idempotencyKey)) {
                throw new InvalidArgumentException('Idempotency key must be 1–255 visible ASCII characters.');
            }
            $headers['Idempotency-Key'] = $idempotencyKey;
        }

        $payload = null;
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
            $payload = self::encode($body);
        }
        $url = self::BASE_URL . $path;
        if ($query !== []) {
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }

        /** @var string $key */
        $key = $this->apiKey->getValue();
        $headers['Authorization'] = 'Bearer ' . $key;
        $request = new Request($method, $url, $headers, $payload);
        try {
            $response = $this->httpClient->sendRequest($request);
        } catch (ClientExceptionInterface) {
            // PSR-18 exceptions can retain the complete authorized request.
            throw new TransportException('Vastorg request failed before a response was received.');
        }

        $status = $response->getStatusCode();
        $replayed = strtolower($response->getHeaderLine('Idempotent-Replayed')) === 'true';
        $retry = $response->getHeaderLine('Retry-After');
        $retryAfter = preg_match('/\A[0-9]+\z/', $retry) ? (int) $retry : null;
        $location = $response->getHeaderLine('Location');

        try {
            $stream = $response->getBody();
            if ($stream->isSeekable()) {
                $stream->rewind();
            }
            $raw = $stream->getContents();
        } catch (RuntimeException) {
            throw new TransportException('Vastorg response could not be read.');
        }

        try {
            $data = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new UnexpectedResponseException($status, $retryAfter, $replayed);
        }
        if (!is_array($data) || $status < 200 || $status >= 300) {
            $error = is_array($data) ? ($data['error'] ?? null) : null;
            if (is_array($error) && is_string($error['code'] ?? null) && is_string($error['message'] ?? null)) {
                throw new ApiException(
                    $status,
                    str_replace($key, '[REDACTED]', $error['code']),
                    str_replace($key, '[REDACTED]', $error['message']),
                    is_string($error['field'] ?? null) ? str_replace($key, '[REDACTED]', $error['field']) : null,
                    self::redact($error['details'] ?? null, $key),
                    $retryAfter,
                    $replayed,
                );
            }
            throw new UnexpectedResponseException($status, $retryAfter, $replayed);
        }

        if (!self::matches($data, $object)) {
            throw new UnexpectedResponseException($status, $retryAfter, $replayed);
        }

        /** @var Responses[K] $data */
        return new ApiResponse($data, $status, $replayed, $location === '' ? null : $location);
    }

    private static function redact(mixed $value, #[SensitiveParameter] string $secret): mixed
    {
        if (is_string($value)) {
            return str_replace($secret, '[REDACTED]', $value);
        }
        if (!is_array($value)) {
            return $value;
        }
        $result = [];
        foreach ($value as $key => $item) {
            $name = is_string($key) ? str_replace($secret, '[REDACTED]', $key) : $key;
            $result[$name] = self::redact($item, $secret);
        }
        return $result;
    }

    /** @param array<array-key, mixed> $body */
    private static function encode(array $body): string
    {
        foreach ($body as $key => $_) {
            if (!is_string($key)) {
                throw new InvalidArgumentException('Expected an associative request array.');
            }
        }
        try {
            // An empty cancellation request is an object. Preserve lists inside it.
            $encoded = json_encode((object) $body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (JsonException $error) {
            throw new InvalidArgumentException('Request body cannot be encoded as JSON.', previous: $error);
        }
        if (strlen($encoded) > self::MAX_BODY_BYTES) {
            throw new InvalidArgumentException('Request body exceeds 64 KiB.');
        }
        return $encoded;
    }

    /**
     * Check the response envelope. Keep new fields and enum values from v1 intact.
     *
     * @param array<array-key, mixed> $data
     * @param key-of<Responses> $object
     */
    private static function matches(array $data, string $object): bool
    {
        if (($data['object'] ?? null) !== $object) {
            return false;
        }
        return match ($object) {
            'shipment' => is_string($data['id'] ?? null) && $data['id'] !== '',
            'documents' => is_string($data['label'] ?? null) && is_string($data['shipment_id'] ?? null),
            'quote' => is_array($data['options'] ?? null) && array_is_list($data['options']),
            'pickup_availability' => is_array($data['dates'] ?? null) && array_is_list($data['dates']),
            'list' => is_array($data['data'] ?? null) && array_is_list($data['data'])
                && is_bool($data['has_more'] ?? null)
                && array_key_exists('next_cursor', $data)
                && ($data['next_cursor'] === null || is_string($data['next_cursor']))
                && self::containsShipments($data['data']),
        };
    }

    /** @param list<mixed> $rows */
    private static function containsShipments(array $rows): bool
    {
        foreach ($rows as $row) {
            if (!is_array($row) || !self::matches($row, 'shipment')) {
                return false;
            }
        }
        return true;
    }
}
