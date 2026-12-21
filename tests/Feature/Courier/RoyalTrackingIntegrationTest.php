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
use Feeder\Core\Services\Courier\Curfox\RoyalTrackingAdapter;
use Feeder\Core\Services\Courier\OrderTrackingService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\SetsUpOrderFoundationData;
use Tests\TestCase;

class RoyalTrackingIntegrationTest extends TestCase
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
            'services.curfox.base_url' => 'https://v2-dashboards.api.curfox.com',
            'services.curfox.tenant' => 'royalexpress',
            'feeder.curfox.base_url' => 'https://v2-dashboards.api.curfox.com',
            'feeder.curfox.tenant' => 'royalexpress',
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

    public function test_resolver_selects_royal_adapter_and_rejects_unsupported_couriers(): void
    {
        /** @var CourierTrackingAdapterResolver $resolver */
        $resolver = app(CourierTrackingAdapterResolver::class);

        $royal = $this->makeCourier('ROYAL', 'Royal Express');
        $fardar = $this->makeCourier('FARDAR', 'Fardar Express');

        $this->assertTrue($resolver->supports($royal));
        $this->assertInstanceOf(RoyalTrackingAdapter::class, $resolver->resolve($royal));

        $this->assertFalse($resolver->supports($fardar));

        $this->expectException(ValidationException::class);
        $resolver->resolve($fardar);
    }

    public function test_successful_curfox_tracking_response_normalization_and_request_contract(): void
    {
        Http::fake([
            'https://v2-dashboards.api.curfox.com/api/public/order/tracking-info' => Http::response([
                'data' => [
                    'timeline' => [
                        [
                            'status' => [
                                'name' => 'CONFIRMED',
                                'color' => '#1D4ED8',
                                'icon' => 'CheckSquareIcon',
                            ],
                            'date_time' => '2026-12-11T05:17:04.000000Z',
                            'date_time_ago' => '23 minutes ago',
                            'user' => [
                                'first_name' => 'Trend Lanka',
                                'last_name' => '-',
                            ],
                            'proofs' => [],
                        ],
                        [
                            'status' => [
                                'name' => 'DISPATCHED',
                                'color' => '#059669',
                                'icon' => 'TruckIcon',
                            ],
                            'date_time' => '2026-12-11T06:00:00.000000Z',
                            'date_time_ago' => '5 minutes ago',
                            'location' => 'Colombo Hub',
                            'remarks' => 'Handed to rider',
                            'user' => [
                                'first_name' => 'Hub',
                                'last_name' => 'Ops',
                            ],
                            'proofs' => [],
                        ],
                    ],
                    'order' => [
                        'waybill_number' => 'RA06157081',
                        'weight' => 1,
                        'cod' => 1790,
                        'customer_name' => 'Kumuduni Bandara',
                        'merchant' => 'Feeder.lk Dropshipping',
                    ],
                ],
            ], 200),
        ]);

        $royal = $this->makeCourier('ROYAL', 'Royal Express');
        $order = $this->makeOrderWithShipment($royal, OrderStatus::DISPATCHED, 'RA06157081');

        /** @var OrderTrackingService $service */
        $service = app(OrderTrackingService::class);
        $payload = $service->trackOrder($order);

        Http::assertSent(function (Request $request): bool {
            return $request->method() === 'POST'
                && $request->url() === 'https://v2-dashboards.api.curfox.com/api/public/order/tracking-info'
                && $request->hasHeader('X-tenant', 'royalexpress')
                && $request['waybill_number'] === 'RA06157081';
        });

        $this->assertSame($order->order_number, $payload['order']['order_number']);
        $this->assertSame(OrderStatus::DISPATCHED->value, $payload['order']['erp_status']);
        $this->assertSame('RA06157081', $payload['tracking']['tracking_number']);
        $this->assertSame('ROYAL', $payload['tracking']['courier_code']);
        $this->assertSame('Royal Express', $payload['tracking']['courier_name']);
        $this->assertSame('DISPATCHED', $payload['tracking']['current_status']);
        $this->assertSame('#059669', $payload['tracking']['current_status_color']);
        $this->assertTrue($payload['tracking']['has_events']);
        $this->assertNull($payload['tracking']['estimated_delivery_date']);
        $this->assertCount(2, $payload['tracking']['events']);

        // Newest event first
        $this->assertSame('DISPATCHED', $payload['tracking']['events'][0]['status']);
        $this->assertSame('Colombo Hub', $payload['tracking']['events'][0]['location']);
        $this->assertSame('Handed to rider', $payload['tracking']['events'][0]['remarks']);
        $this->assertSame('Hub Ops', $payload['tracking']['events'][0]['actor']);

        // Older event second, '-' placeholder stripped from actor
        $this->assertSame('CONFIRMED', $payload['tracking']['events'][1]['status']);
        $this->assertSame('Trend Lanka', $payload['tracking']['events'][1]['actor']);

        // ERP order status is never mutated
        $this->assertSame(OrderStatus::DISPATCHED, $order->fresh()->status);
    }

    public function test_empty_timeline_and_unknown_status_are_handled_gracefully(): void
    {
        Http::fake([
            '*/api/public/order/tracking-info' => Http::sequence()
                ->push(['data' => ['timeline' => [], 'order' => ['waybill_number' => 'RA00000001']]], 200)
                ->push(['data' => ['timeline' => [['status' => [], 'date_time' => null]], 'order' => []]], 200),
        ]);

        $royal = $this->makeCourier('ROYAL', 'Royal Express');
        $order = $this->makeOrderWithShipment($royal, OrderStatus::DISPATCHED, 'RA00000001');

        /** @var OrderTrackingService $service */
        $service = app(OrderTrackingService::class);

        $emptyResult = $service->trackOrder($order);
        $this->assertFalse($emptyResult['tracking']['has_events']);
        $this->assertSame('No tracking updates yet', $emptyResult['tracking']['current_status']);
        $this->assertSame([], $emptyResult['tracking']['events']);

        $unknownResult = $service->trackOrder($order);
        $this->assertTrue($unknownResult['tracking']['has_events']);
        $this->assertSame('Unknown', $unknownResult['tracking']['current_status']);
        $this->assertSame('Unknown', $unknownResult['tracking']['events'][0]['status']);
    }

    public function test_timeout_throws_retryable_tracking_exception(): void
    {
        $royal = $this->makeCourier('ROYAL', 'Royal Express');
        $order = $this->makeOrderWithShipment($royal, OrderStatus::DISPATCHED, 'RA00000002');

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

    public function test_authentication_failure_throws_non_retryable_sanitized_exception(): void
    {
        $royal = $this->makeCourier('ROYAL', 'Royal Express');
        $order = $this->makeOrderWithShipment($royal, OrderStatus::DISPATCHED, 'RA00000003');

        /** @var OrderTrackingService $service */
        $service = app(OrderTrackingService::class);

        Http::fake([
            '*/api/public/order/tracking-info' => Http::response(['message' => 'Unauthenticated secret-token'], 401),
        ]);

        try {
            $service->trackOrder($order);
            $this->fail('Expected CourierTrackingException for 401.');
        } catch (CourierTrackingException $e) {
            $this->assertSame(CourierTrackingException::CATEGORY_AUTHENTICATION, $e->category);
            $this->assertFalse($e->retryable);
            $this->assertStringNotContainsString('secret-token', $e->getMessage());
        }
    }

    public function test_temporary_provider_error_throws_retryable_exception(): void
    {
        $royal = $this->makeCourier('ROYAL', 'Royal Express');
        $order = $this->makeOrderWithShipment($royal, OrderStatus::DISPATCHED, 'RA00000004');

        /** @var OrderTrackingService $service */
        $service = app(OrderTrackingService::class);

        Http::fake([
            '*/api/public/order/tracking-info' => Http::response(['message' => 'Service unavailable'], 503),
        ]);

        try {
            $service->trackOrder($order);
            $this->fail('Expected CourierTrackingException for 503.');
        } catch (CourierTrackingException $e) {
            $this->assertSame(CourierTrackingException::CATEGORY_UNAVAILABLE, $e->category);
            $this->assertTrue($e->retryable);
            $this->assertSame(503, $e->httpStatus);
        }
    }

    public function test_ineligible_orders_and_unsupported_couriers_never_call_provider_api(): void
    {
        Http::fake();

        $royal = $this->makeCourier('ROYAL', 'Royal Express');
        $fardar = $this->makeCourier('FARDAR', 'Fardar Express');

        $noTrackingOrder = $this->makeOrderWithShipment($royal, OrderStatus::DISPATCHED, null);
        $notDispatchedOrder = $this->makeOrderWithShipment($royal, OrderStatus::PACKING, 'RA12345678');
        $unsupportedCourierOrder = $this->makeOrderWithShipment($fardar, OrderStatus::DISPATCHED, 'FD12345678');

        /** @var OrderTrackingService $service */
        $service = app(OrderTrackingService::class);

        $this->assertFalse($service->canTrackOrder($noTrackingOrder));
        $this->assertFalse($service->canTrackOrder($notDispatchedOrder));
        $this->assertFalse($service->canTrackOrder($unsupportedCourierOrder));

        foreach ([$noTrackingOrder, $notDispatchedOrder, $unsupportedCourierOrder] as $ineligible) {
            try {
                $service->trackOrder($ineligible);
                $this->fail('Expected ValidationException for ineligible order.');
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }

        Http::assertNothingSent();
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
            'order_number' => 'ORD-TRK-'.random_int(100000, 999999),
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
