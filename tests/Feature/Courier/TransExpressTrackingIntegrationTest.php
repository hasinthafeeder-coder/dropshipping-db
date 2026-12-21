<?php

namespace Tests\Feature\Courier;

use Feeder\Core\Enums\OrderSource;
use Feeder\Core\Enums\OrderStatus;
use Feeder\Core\Enums\ShipmentStatus;
use Feeder\Core\Exceptions\CourierTrackingException;
use Feeder\Core\Models\Country;
use Feeder\Core\Models\Courier;
use Feeder\Core\Models\CourierCity;
use Feeder\Core\Models\CourierService;
use Feeder\Core\Models\Customer;
use Feeder\Core\Models\Market;
use Feeder\Core\Models\Order;
use Feeder\Core\Models\Shipment;
use Feeder\Core\Services\Courier\CourierTrackingAdapterResolver;
use Feeder\Core\Services\Courier\OrderTrackingService;
use Feeder\Core\Services\Courier\TransExpress\TransExpressTrackingAdapter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\SetsUpOrderFoundationData;
use Tests\TestCase;

class TransExpressTrackingIntegrationTest extends TestCase
{
    use SetsUpOrderFoundationData;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'mysql',
            'database.connections.mysql.url' => null,
            'database.connections.mysql.host' => '127.0.0.1',
            'database.connections.mysql.port' => '3306',
            'database.connections.mysql.database' => 'dropshipping',
            'database.connections.mysql.username' => 'root',
            'database.connections.mysql.password' => 'admin',
            'services.transexpress.base_url' => 'https://portal.transexpress.lk/api',
            'feeder.transexpress.base_url' => 'https://portal.transexpress.lk/api',
        ]);

        DB::purge('mysql');
        DB::reconnect('mysql');
        DB::beginTransaction();

        $this->seedMarketLookups();
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        parent::tearDown();
    }

    public function test_resolver_selects_transexpress_adapter_and_keeps_unsupported_couriers_fail_closed(): void
    {
        /** @var CourierTrackingAdapterResolver $resolver */
        $resolver = app(CourierTrackingAdapterResolver::class);

        $transExpress = $this->makeCourier('TRANSEXPRESS', 'TransExpress');
        $fardar = $this->makeCourier('FARDAR', 'Fardar Express');

        $this->assertTrue($resolver->supports($transExpress));
        $this->assertInstanceOf(TransExpressTrackingAdapter::class, $resolver->resolve($transExpress));

        $this->assertFalse($resolver->supports($fardar));

        $this->expectException(ValidationException::class);
        $resolver->resolve($fardar);
    }

    public function test_successful_transexpress_tracking_request_contract_and_normalization(): void
    {
        Http::fake([
            'https://portal.transexpress.lk/api/tracking' => Http::response([
                'data' => [
                    'waybill_id' => 'STLBGsjdg8m00017',
                    'order_no' => '55555555',
                    'customer_name' => 'Customer 726528',
                    'customer_address' => 'Customer Address 726528',
                    'customer_district' => 'Colombo',
                    'customer_city' => 'Colombo 01',
                    'customer_phone_no' => '0112555555',
                    'weight' => null,
                    'placed_date' => '2021-09-27T11:26:25.000000Z',
                    'completed date' => null,
                    'current_status' => 'Canceled',
                    'status_history' => [
                        [
                            'name' => 'Processing',
                            'remarks' => 'Enter by U DROP INTERNATIONAL (PVT) LTD',
                            'added_date' => '2021-09-27T11:26:25.000000Z',
                        ],
                        [
                            'name' => 'Canceled',
                            'remarks' => 'Request by Client',
                            'added_date' => '2021-09-30T05:55:34.000000Z',
                        ],
                    ],
                ],
            ], 200),
        ]);

        $transExpress = $this->makeCourier('TRANSEXPRESS', 'TransExpress');
        $order = $this->makeOrderWithShipment($transExpress, OrderStatus::DISPATCHED, 'STLBGsjdg8m00017');

        /** @var OrderTrackingService $service */
        $service = app(OrderTrackingService::class);
        $payload = $service->trackOrder($order);

        Http::assertSent(function (Request $request): bool {
            return $request->method() === 'POST'
                && $request->url() === 'https://portal.transexpress.lk/api/tracking'
                && str_contains(strtolower((string) $request->header('Content-Type')[0] ?? ''), 'application/json')
                && str_contains(strtolower((string) $request->header('Accept')[0] ?? ''), 'application/json')
                && $request['waybill_id'] === 'STLBGsjdg8m00017';
        });

        $this->assertSame($order->order_number, $payload['order']['order_number']);
        $this->assertSame(OrderStatus::DISPATCHED->value, $payload['order']['erp_status']);
        $this->assertSame('STLBGsjdg8m00017', $payload['tracking']['tracking_number']);
        $this->assertSame('TRANSEXPRESS', $payload['tracking']['courier_code']);
        $this->assertSame('TransExpress', $payload['tracking']['courier_name']);
        $this->assertSame('Canceled', $payload['tracking']['current_status']);
        $this->assertTrue($payload['tracking']['has_events']);
        $this->assertTrue($payload['tracking']['supports_history']);
        $this->assertCount(2, $payload['tracking']['events']);

        // Newest event first
        $this->assertSame('Canceled', $payload['tracking']['events'][0]['status']);
        $this->assertSame('Request by Client', $payload['tracking']['events'][0]['remarks']);
        $this->assertNotNull($payload['tracking']['events'][0]['occurred_at']);
        $this->assertNotNull($payload['tracking']['events'][0]['occurred_at_formatted']);

        // Older event second
        $this->assertSame('Processing', $payload['tracking']['events'][1]['status']);
        $this->assertSame('Enter by U DROP INTERNATIONAL (PVT) LTD', $payload['tracking']['events'][1]['remarks']);

        // Customer PII must never be exposed in tracking payload
        $encoded = json_encode($payload);
        $this->assertIsString($encoded);
        $this->assertStringNotContainsString('Customer 726528', $encoded);
        $this->assertStringNotContainsString('Customer Address 726528', $encoded);
        $this->assertStringNotContainsString('0112555555', $encoded);

        // ERP order status is never mutated
        $this->assertSame(OrderStatus::DISPATCHED, $order->fresh()->status);
    }

    public function test_null_and_missing_optional_fields_are_tolerated(): void
    {
        Http::fake([
            'https://portal.transexpress.lk/api/tracking' => Http::response([
                'data' => [
                    'current_status' => null,
                    'status_history' => [
                        [
                            'name' => null,
                            'remarks' => null,
                            'added_date' => null,
                        ],
                    ],
                ],
            ], 200),
        ]);

        $transExpress = $this->makeCourier('TRANSEXPRESS', 'TransExpress');
        $order = $this->makeOrderWithShipment($transExpress, OrderStatus::DISPATCHED, 'TE-OPT-001');

        /** @var OrderTrackingService $service */
        $service = app(OrderTrackingService::class);
        $payload = $service->trackOrder($order);

        $this->assertSame('TE-OPT-001', $payload['tracking']['tracking_number']);
        $this->assertSame('Unknown', $payload['tracking']['current_status']);
        $this->assertTrue($payload['tracking']['has_events']);
        $this->assertCount(1, $payload['tracking']['events']);
        $this->assertSame('Unknown', $payload['tracking']['events'][0]['status']);
        $this->assertNull($payload['tracking']['events'][0]['remarks']);
        $this->assertNull($payload['tracking']['events'][0]['occurred_at']);
        $this->assertNull($payload['tracking']['events'][0]['occurred_at_formatted']);
    }

    public function test_invalid_waybill_response_throws_not_found_exception(): void
    {
        $transExpress = $this->makeCourier('TRANSEXPRESS', 'TransExpress');
        $order = $this->makeOrderWithShipment($transExpress, OrderStatus::DISPATCHED, 'INVALID-WB-1');

        /** @var OrderTrackingService $service */
        $service = app(OrderTrackingService::class);

        Http::fake([
            'https://portal.transexpress.lk/api/tracking' => Http::sequence()
                ->push([
                    'errors' => [
                        'waybill_id' => ['The selected waybill id is invalid.'],
                    ],
                ], 422)
                ->push([
                    'errors' => [
                        'waybill_id' => ['The selected waybill id is invalid.'],
                    ],
                ], 200),
        ]);

        foreach ([422, 200] as $statusCode) {
            try {
                $service->trackOrder($order);
                $this->fail("Expected CourierTrackingException for invalid waybill ({$statusCode}).");
            } catch (CourierTrackingException $e) {
                $this->assertSame(CourierTrackingException::CATEGORY_NOT_FOUND, $e->category);
                $this->assertSame(404, $e->httpStatus);
            }
        }
    }

    public function test_invalid_json_and_unexpected_response_shape_throw_invalid_response_exception(): void
    {
        $transExpress = $this->makeCourier('TRANSEXPRESS', 'TransExpress');
        $order = $this->makeOrderWithShipment($transExpress, OrderStatus::DISPATCHED, 'TE-BAD-JSON');

        /** @var OrderTrackingService $service */
        $service = app(OrderTrackingService::class);

        Http::fake([
            'https://portal.transexpress.lk/api/tracking' => Http::sequence()
                ->push('<html>not json</html>', 200, ['Content-Type' => 'text/html'])
                ->push(['unexpected' => 'shape'], 200),
        ]);

        for ($i = 0; $i < 2; $i++) {
            try {
                $service->trackOrder($order);
                $this->fail('Expected CourierTrackingException for invalid payload.');
            } catch (CourierTrackingException $e) {
                $this->assertSame(CourierTrackingException::CATEGORY_INVALID_RESPONSE, $e->category);
                $this->assertTrue($e->retryable);
                $this->assertSame(502, $e->httpStatus);
            }
        }
    }

    public function test_http_4xx_and_5xx_responses_throw_sanitized_exceptions(): void
    {
        $transExpress = $this->makeCourier('TRANSEXPRESS', 'TransExpress');
        $order = $this->makeOrderWithShipment($transExpress, OrderStatus::DISPATCHED, 'TE-HTTP-ERR');

        /** @var OrderTrackingService $service */
        $service = app(OrderTrackingService::class);

        Http::fake([
            'https://portal.transexpress.lk/api/tracking' => Http::sequence()
                ->push(['message' => 'Unauthorized secret'], 401)
                ->push(['message' => 'Internal server error'], 500)
                ->push(['message' => 'Bad request'], 400),
        ]);

        try {
            $service->trackOrder($order);
            $this->fail('Expected CourierTrackingException for 401.');
        } catch (CourierTrackingException $e) {
            $this->assertSame(CourierTrackingException::CATEGORY_AUTHENTICATION, $e->category);
            $this->assertFalse($e->retryable);
            $this->assertStringNotContainsString('secret', $e->getMessage());
        }

        foreach ([500, 400] as $code) {
            try {
                $service->trackOrder($order);
                $this->fail("Expected CourierTrackingException for {$code}.");
            } catch (CourierTrackingException $e) {
                $this->assertSame(CourierTrackingException::CATEGORY_UNAVAILABLE, $e->category);
                $this->assertTrue($e->retryable);
                $this->assertSame(503, $e->httpStatus);
            }
        }
    }

    public function test_timeout_throws_retryable_tracking_exception(): void
    {
        $transExpress = $this->makeCourier('TRANSEXPRESS', 'TransExpress');
        $order = $this->makeOrderWithShipment($transExpress, OrderStatus::DISPATCHED, 'TE-CONN-ERR');

        /** @var OrderTrackingService $service */
        $service = app(OrderTrackingService::class);

        Http::fake(function (): void {
            throw new ConnectionException('cURL error 28: Operation timed out after 15000 milliseconds');
        });

        try {
            $service->trackOrder($order);
            $this->fail('Expected CourierTrackingException for timeout.');
        } catch (CourierTrackingException $e) {
            $this->assertSame(CourierTrackingException::CATEGORY_TIMEOUT, $e->category);
            $this->assertTrue($e->retryable);
            $this->assertSame(504, $e->httpStatus);
        }
    }

    public function test_connection_failure_throws_retryable_unavailable_exception(): void
    {
        $transExpress = $this->makeCourier('TRANSEXPRESS', 'TransExpress');
        $order = $this->makeOrderWithShipment($transExpress, OrderStatus::DISPATCHED, 'TE-CONN-ERR-2');

        /** @var OrderTrackingService $service */
        $service = app(OrderTrackingService::class);

        Http::fake(function (): void {
            throw new ConnectionException('cURL error 7: Failed to connect to portal.transexpress.lk');
        });

        try {
            $service->trackOrder($order);
            $this->fail('Expected CourierTrackingException for connection failure.');
        } catch (CourierTrackingException $e) {
            $this->assertSame(CourierTrackingException::CATEGORY_UNAVAILABLE, $e->category);
            $this->assertTrue($e->retryable);
            $this->assertSame(503, $e->httpStatus);
        }
    }

    private function makeCourier(string $code, string $name): Courier
    {
        return Courier::query()->updateOrCreate(
            ['code' => $code],
            [
                'uuid' => (string) Str::uuid(),
                'name' => $name,
                'is_active' => true,
            ]
        );
    }

    private function makeOrderWithShipment(Courier $courier, OrderStatus $status, ?string $trackingNumber): Order
    {
        $supplier = $this->makeSupplierUser();
        $reseller = $this->makeResellerUser();

        $service = CourierService::query()->firstOrCreate(
            [
                'courier_id' => $courier->id,
                'code' => 'STANDARD',
            ],
            [
                'uuid' => (string) Str::uuid(),
                'name' => 'Standard Delivery',
                'external_service_id' => strtolower($courier->code).'-std',
                'is_active' => true,
            ]
        );

        $city = CourierCity::query()->firstOrCreate(
            [
                'courier_id' => $courier->id,
                'city_name' => 'Colombo',
            ],
            [
                'uuid' => (string) Str::uuid(),
                'district_name' => 'Colombo',
                'name' => 'Colombo',
                'external_city_code' => 'COL-01',
                'is_active' => true,
            ]
        );

        $market = Market::query()->where('code', 'LK')->first() ?? Market::query()->firstOrFail();
        $countryId = $market->country_id ?? Country::query()->value('id');

        $customer = Customer::query()->create([
            'uuid' => (string) Str::uuid(),
            'display_name' => 'Test Customer',
            'primary_country_id' => $countryId,
        ]);

        $order = Order::query()->create([
            'uuid' => (string) Str::uuid(),
            'order_number' => 'ORD-TE-'.random_int(100000, 999999),
            'source' => OrderSource::MANUAL,
            'status' => $status,
            'market_id' => $market->id,
            'currency_id' => $market->currency_id,
            'market_code_snapshot' => 'LK',
            'currency_code_snapshot' => 'LKR',
            'reseller_id' => $reseller->id,
            'reseller_company_id' => $reseller->company_id,
            'supplier_id' => $supplier->id,
            'customer_id' => $customer->id,
            'customer_name_snapshot' => 'Test Customer',
            'primary_phone_snapshot' => '077'.random_int(1000000, 9999999),
            'primary_phone_country_id' => $countryId,
            'items_subtotal' => 1500,
            'courier_fee_amount' => 290,
            'customer_payable_amount' => 1790,
        ]);

        Shipment::query()->create([
            'uuid' => (string) Str::uuid(),
            'order_id' => $order->id,
            'supplier_id' => $supplier->id,
            'courier_id' => $courier->id,
            'courier_service_id' => $service->id,
            'courier_city_id' => $city->id,
            'tracking_number' => $trackingNumber,
            'weight_snapshot' => 1.0,
            'courier_fee_snapshot' => 290,
            'currency_id' => $market->currency_id,
            'status' => ShipmentStatus::BOOKED,
            'booked_at' => now(),
        ]);

        return $order->fresh(['shipment.courier', 'shipment.service']);
    }
}
