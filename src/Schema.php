<?php

declare(strict_types=1);

namespace Jojeringnax\Vastorg;

/**
 * PHPStan aliases for the Vastorg v1 JSON fields.
 * Response enums are open strings because v1 can add values.
 *
 * @see https://www.vastorg.com/docs/api/v1/openapi.json
 *
 * @phpstan-type Location array{
 *     country: string,
 *     city: string,
 *     postal_code?: string,
 *     state?: string,
 * }
 * @phpstan-type Address array{
 *     name: string,
 *     company?: string,
 *     street1: string,
 *     street2?: string,
 *     street3?: string,
 *     city: string,
 *     postal_code: string,
 *     state?: string,
 *     country: string,
 *     phone: string,
 *     email: string,
 *     eori?: string,
 * }
 * @phpstan-type Item array{
 *     type: 'still_red'|'still_white'|'still_rose'|'sparkling'|'champagne'|'cider'|'non_alcoholic',
 *     bottles: int<1, 2000>,
 *     format?: '75cl'|'magnum'|'3l',
 *     abv: int|float,
 *     value_eur: int|float,
 *     description?: string,
 * }
 * @phpstan-type Package array{
 *     length_cm: int|float,
 *     width_cm: int|float,
 *     height_cm: int|float,
 *     weight_kg: int|float,
 *     quantity: int<1, 999>,
 * }
 * @phpstan-type Packaging array{
 *     type: 'own_cartons',
 *     cartons?: int<1, 2000>,
 * }|array{
 *     type: 'own_packages',
 *     packages: non-empty-list<Package>,
 * }|array{
 *     type: 'vastorg_cartons',
 * }
 * @phpstan-type PickupWindow array{
 *     date: string,
 *     ready_time: string,
 *     close_time: string,
 *     instructions?: string,
 * }
 * @phpstan-type Pickup array{
 *     type: 'collection',
 *     date: string,
 *     ready_time: string,
 *     close_time: string,
 *     instructions?: string,
 * }|array{
 *     type: 'dropoff',
 * }|array{
 *     type: 'later',
 * }
 * @phpstan-type Service array{
 *     carrier: 'fedex'|'dhl'|'chronopost',
 *     service_code: string,
 *     account_kind?: string,
 * }|array{
 *     mode: 'cheapest',
 *     max_transit_days?: int<1, 60>,
 * }
 * @phpstan-type CancelRequest array{
 *     reason?: string,
 * }
 * @phpstan-type RateRequest array{
 *     origin: Location,
 *     destination: Location,
 *     recipient_type: 'individual'|'business',
 *     items: non-empty-list<Item>,
 *     packaging: Packaging,
 *     insurance: bool,
 *     ddp?: bool,
 *     excise_managed?: bool,
 *     export_reason?: 'commercial'|'sample'|'gift',
 *     pickup_type?: 'collection'|'dropoff'|'later',
 *     max_transit_days?: int<1, 60>,
 * }
 * @phpstan-type ShipmentRequest array{
 *     shipper: Address,
 *     recipient: Address,
 *     recipient_type: 'individual'|'business',
 *     items: non-empty-list<Item>,
 *     packaging: Packaging,
 *     insurance: bool,
 *     ddp?: bool,
 *     excise_managed?: bool,
 *     export_reason?: 'commercial'|'sample'|'gift',
 *     export_regime?: 'duty_paid'|'duty_suspended',
 *     excise_acknowledged?: bool,
 *     champagne_certificate?: 'pledge',
 *     service: Service,
 *     max_price_ttc?: int|float,
 *     pickup: Pickup,
 *     accepted_terms_version: string,
 *     notification_email?: string,
 * }
 * @phpstan-type ShipmentFilters array{
 *     limit?: int<1, 100>|numeric-string,
 *     cursor?: string,
 *     created_after?: string,
 *     created_before?: string,
 *     status?: 'awaiting_payment'|'paid'|'label_created'|'awaiting_pickup'|'label_failed'|'voided'|'deleted',
 * }
 * @phpstan-type PickupQuery array{
 *     carrier: 'fedex',
 *     postal_code: string,
 *     service_code: string,
 *     destination_country: string,
 * }|array{
 *     carrier: 'dhl',
 *     postal_code: string,
 *     service_code?: string,
 *     destination_country?: string,
 * }
 *
 * @phpstan-type Price array{
 *     currency: string,
 *     transport: int|float,
 *     insurance: int|float,
 *     packing: int|float,
 *     broker_fee: int|float,
 *     excise_duty: int|float,
 *     excise_fee: int|float,
 *     ddp_duties: int|float,
 *     ddp_fee: int|float,
 *     subtotal_ht: int|float,
 *     vat: int|float,
 *     total_ttc: int|float,
 * }
 * @phpstan-type QuoteOption array{
 *     carrier: string,
 *     carrier_name: string,
 *     service_code: string,
 *     service_name: string,
 *     account_kind: string|null,
 *     transit_days: int|null,
 *     dropoff: bool,
 *     pickup_types: list<string>,
 *     ddp_priced: bool,
 *     price: Price,
 * }
 * @phpstan-type Quote array{
 *     object: 'quote',
 *     quoted_at: string,
 *     estimated: bool,
 *     pricing_tier: string,
 *     options: list<QuoteOption>,
 *     cheapest: array{carrier: string, service_code: string, account_kind: string|null}|null,
 *     unavailable_carriers: list<array{carrier: string, reason: string}>,
 * }
 * @phpstan-type ShipmentPickup array{
 *     type: string|null,
 *     status: string|null,
 *     date: string|null,
 *     ready_time: string|null,
 *     close_time: string|null,
 *     confirmation: string|null,
 * }
 * @phpstan-type Shipment array{
 *     object: 'shipment',
 *     id: string,
 *     reference: string,
 *     status: string,
 *     test: bool,
 *     carrier: string,
 *     service_code: string,
 *     service_name: string|null,
 *     account_kind: string|null,
 *     dropoff: bool,
 *     tracking_number: string|null,
 *     tracking_url: string|null,
 *     tracking: array{
 *         status: string|null,
 *         detail: string|null,
 *         estimated_delivery: string|null,
 *         delivered_on: string|null,
 *         checked_at: string|null,
 *     },
 *     ddp: bool,
 *     ddp_priced: bool,
 *     price: Price,
 *     pickup: ShipmentPickup,
 *     documents_ready: bool,
 *     cancellation: array{requested: string|null, requested_at: string|null},
 *     created_at: string,
 * }
 * @phpstan-type ShipmentList array{
 *     object: 'list',
 *     data: list<Shipment>,
 *     has_more: bool,
 *     next_cursor: string|null,
 * }
 * @phpstan-type Documents array{
 *     object: 'documents',
 *     shipment_id: string,
 *     expires_at: string,
 *     label: string,
 *     commercial_invoice: string|null,
 *     packing_list: string|null,
 * }
 * @phpstan-type PickupAvailability array{
 *     object: 'pickup_availability',
 *     carrier: string,
 *     dates: list<string>,
 *     courier_window: array{opens: string, closes: string, min_overlap_minutes: int}|null,
 *     slots: list<array{
 *         date: string|null,
 *         available: bool,
 *         cut_off_time: string|null,
 *         default_ready_time: string|null,
 *     }>,
 * }
 * @phpstan-type Responses array{
 *     quote: Quote,
 *     shipment: Shipment,
 *     documents: Documents,
 *     list: ShipmentList,
 *     pickup_availability: PickupAvailability,
 * }
 */
final class Schema
{
    private function __construct()
    {
    }
}
