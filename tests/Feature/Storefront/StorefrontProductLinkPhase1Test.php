<?php

namespace Tests\Feature\Storefront;

use Feeder\Core\Enums\ProductApprovalStatus;
use Feeder\Core\Enums\ProductStatus;
use Feeder\Core\Models\StorefrontProductLink;
use Feeder\Core\Models\User;
use Feeder\Core\Services\Storefront\StorefrontProductLinkService;
use Feeder\Core\Services\UuidService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\Support\SetsUpOrderFoundationData;
use Tests\TestCase;

class StorefrontProductLinkPhase1Test extends TestCase
{
    use SetsUpOrderFoundationData;

    private StorefrontProductLinkService $links;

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
            'feeder.storefront.public_url' => 'https://store.example.com/',
        ]);
        DB::purge('mysql');
        DB::reconnect('mysql');

        $this->ensureStorefrontSchema();

        DB::beginTransaction();

        $this->seedMarketLookups();
        $this->links = app(StorefrontProductLinkService::class);
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        parent::tearDown();
    }

    public function test_first_time_link_generation_creates_unique_short_token(): void
    {
        [$reseller, $product] = $this->eligibleResellerAndProduct();

        $link = $this->links->ensureLink($reseller, $product);

        $this->assertSame(8, strlen($link->token));
        $this->assertTrue($this->links->isValidTokenFormat($link->token));
        $this->assertSame((int) $reseller->id, (int) $link->reseller_id);
        $this->assertSame((int) $product->id, (int) $link->product_id);
        $this->assertSame(
            'https://store.example.com/'.$link->token,
            $this->links->publicUrl($link)
        );
        $this->assertStringNotContainsString((string) $product->id, $this->links->publicUrl($link));
        $this->assertStringNotContainsString((string) $reseller->id, $this->links->publicUrl($link));
    }

    public function test_repeated_generation_returns_the_same_link(): void
    {
        [$reseller, $product] = $this->eligibleResellerAndProduct();

        $first = $this->links->ensureLink($reseller, $product);
        $second = $this->links->ensureLink($reseller, $product);

        $this->assertSame($first->id, $second->id);
        $this->assertSame($first->token, $second->token);
        $this->assertSame(1, StorefrontProductLink::query()
            ->where('reseller_id', $reseller->id)
            ->where('product_id', $product->id)
            ->count());
    }

    public function test_concurrent_duplicate_generation_recovers_existing_row(): void
    {
        [$reseller, $product] = $this->eligibleResellerAndProduct();

        $existing = StorefrontProductLink::query()->create([
            'uuid' => UuidService::generate(),
            'reseller_id' => $reseller->id,
            'product_id' => $product->id,
            'token' => 'Ab12Cd34',
        ]);

        $resolved = $this->links->ensureLink($reseller, $product);

        $this->assertSame($existing->id, $resolved->id);
        $this->assertSame('Ab12Cd34', $resolved->token);
        $this->assertSame(1, StorefrontProductLink::query()
            ->where('reseller_id', $reseller->id)
            ->where('product_id', $product->id)
            ->count());
    }

    public function test_unique_indexes_protect_reseller_product_and_token(): void
    {
        $this->assertTrue(Schema::hasTable('storefront_product_links'));

        [$reseller, $product] = $this->eligibleResellerAndProduct();
        $link = $this->links->ensureLink($reseller, $product);

        $this->expectException(\Illuminate\Database\QueryException::class);

        StorefrontProductLink::query()->create([
            'uuid' => UuidService::generate(),
            'reseller_id' => $reseller->id,
            'product_id' => $product->id,
            'token' => 'ZzYyXxWw',
        ]);

        unset($link);
    }

    public function test_token_uniqueness_constraint_rejects_duplicate_tokens(): void
    {
        [$resellerA, $productA] = $this->eligibleResellerAndProduct();
        [$resellerB, $productB] = $this->eligibleResellerAndProduct();

        StorefrontProductLink::query()->create([
            'uuid' => UuidService::generate(),
            'reseller_id' => $resellerA->id,
            'product_id' => $productA->id,
            'token' => 'SameTok1',
        ]);

        $this->expectException(\Illuminate\Database\QueryException::class);

        StorefrontProductLink::query()->create([
            'uuid' => UuidService::generate(),
            'reseller_id' => $resellerB->id,
            'product_id' => $productB->id,
            'token' => 'SameTok1',
        ]);
    }

    public function test_unauthorized_reseller_cannot_generate_link(): void
    {
        $assignedReseller = $this->makeResellerUser();
        $otherReseller = $this->makeResellerUser();
        $supplier = $this->makeSupplierUser();
        $this->assignSupplierToReseller($assignedReseller, $supplier);
        $product = $this->makeSupplierProductVariant($supplier)['product'];
        $product->forceFill(['price_locked' => true])->save();

        $this->expectException(ValidationException::class);

        $this->links->ensureLink($otherReseller, $product->fresh());
    }

    public function test_invalid_token_resolves_to_null(): void
    {
        $this->assertNull($this->links->resolveEligibleByToken(''));
        $this->assertNull($this->links->resolveEligibleByToken('short'));
        $this->assertNull($this->links->resolveEligibleByToken('too-long1'));
        $this->assertNull($this->links->resolveEligibleByToken('!!!!!!!!'));
        $this->assertNull($this->links->resolveEligibleByToken('NoSuchTk'));
    }

    public function test_web_visible_off_blocks_generation_and_resolution(): void
    {
        [$reseller, $product] = $this->eligibleResellerAndProduct();
        $link = $this->links->ensureLink($reseller, $product);

        $product->forceFill(['web_visible' => false])->save();

        $this->assertNull($this->links->resolveEligibleByToken($link->token));

        $this->expectException(ValidationException::class);
        $this->links->ensureLink($reseller, $product->fresh());
    }

    public function test_unapproved_product_blocks_generation_and_resolution(): void
    {
        [$reseller, $product] = $this->eligibleResellerAndProduct();
        $link = $this->links->ensureLink($reseller, $product);

        $product->forceFill([
            'approval_status' => ProductApprovalStatus::PENDING_REVIEW,
            'pending_changes' => null,
            'approved_at' => null,
        ])->save();

        $this->assertNull($this->links->resolveEligibleByToken($link->token));

        $this->expectException(ValidationException::class);
        $this->links->ensureLink($reseller, $product->fresh());
    }

    public function test_disabled_product_keeps_row_but_resolve_returns_null(): void
    {
        [$reseller, $product] = $this->eligibleResellerAndProduct();
        $link = $this->links->ensureLink($reseller, $product);

        $product->forceFill(['status' => ProductStatus::INACTIVE])->save();

        $this->assertNull($this->links->resolveEligibleByToken($link->token));
        $this->assertDatabaseHas('storefront_product_links', [
            'id' => $link->id,
            'token' => $link->token,
        ]);

        $product->forceFill(['status' => ProductStatus::ACTIVE])->save();

        $restored = $this->links->resolveEligibleByToken($link->token);
        $this->assertNotNull($restored);
        $this->assertSame($link->id, $restored->id);
    }

    public function test_resolve_attributes_correct_reseller_and_product(): void
    {
        [$resellerA, $productA] = $this->eligibleResellerAndProduct();
        [$resellerB, $productB] = $this->eligibleResellerAndProduct();

        $linkA = $this->links->ensureLink($resellerA, $productA);
        $linkB = $this->links->ensureLink($resellerB, $productB);

        $resolvedA = $this->links->resolveEligibleByToken($linkA->token);
        $resolvedB = $this->links->resolveEligibleByToken($linkB->token);

        $this->assertSame((int) $resellerA->id, (int) $resolvedA->reseller_id);
        $this->assertSame((int) $productA->id, (int) $resolvedA->product_id);
        $this->assertSame((int) $resellerB->id, (int) $resolvedB->reseller_id);
        $this->assertSame((int) $productB->id, (int) $resolvedB->product_id);
        $this->assertNotSame($linkA->token, $linkB->token);
    }

    public function test_system_visible_off_blocks_resolution(): void
    {
        [$reseller, $product] = $this->eligibleResellerAndProduct();
        $link = $this->links->ensureLink($reseller, $product);

        $product->forceFill(['system_visible' => false])->save();

        $this->assertNull($this->links->resolveEligibleByToken($link->token));
    }

    /**
     * @return array{0: User, 1: \Feeder\Core\Models\Product}
     */
    private function eligibleResellerAndProduct(): array
    {
        $reseller = $this->makeResellerUser();
        $supplier = $this->makeSupplierUser();
        $this->assignSupplierToReseller($reseller, $supplier);
        $product = $this->makeSupplierProductVariant($supplier)['product'];
        $product->forceFill(['price_locked' => true])->save();

        return [$reseller, $product->fresh()];
    }

    private function ensureStorefrontSchema(): void
    {
        if (! Schema::hasTable('storefront_product_links')) {
            $migration = require database_path('migrations/2026_11_17_160000_create_storefront_product_links_table.php');
            $migration->up();
        }

        if (! Schema::hasColumn('storefront_product_links', 'selected_selling_price')) {
            $migration = require database_path('migrations/2026_11_18_120000_add_selected_selling_price_to_storefront_product_links_table.php');
            $migration->up();
        }
    }
}
