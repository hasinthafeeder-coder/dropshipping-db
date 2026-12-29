<?php

namespace Tests\Feature\Authorization;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeliveryServicesReportPermissionMigrationTest extends TestCase
{
    private const MIGRATION = 'migrations/2026_12_25_120000_add_delivery_services_report_permissions.php';

    /**
     * @var array<string, string>
     */
    private array $markerUuids = [
        'reports.view' => 'RPTVIEW0A1',
        'reports.delivery-services' => 'RPTDLVSV0A',
    ];

    private int $adminPortalId;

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
        ]);
        DB::purge('mysql');
        DB::reconnect('mysql');
        DB::beginTransaction();

        $this->adminPortalId = (int) DB::table('portals')->where('code', 'ADMIN')->value('id');
        $this->assertGreaterThan(0, $this->adminPortalId);

        // Start every test from a database without these slugs (rolled back afterwards).
        $existing = DB::table('permissions')
            ->where('portal_id', $this->adminPortalId)
            ->whereIn('slug', array_keys($this->markerUuids))
            ->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $existing)->delete();
        DB::table('user_permissions')->whereIn('permission_id', $existing)->delete();
        DB::table('permissions')->whereIn('id', $existing)->delete();
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        parent::tearDown();
    }

    public function test_up_registers_both_admin_permissions_without_granting_any_role(): void
    {
        $otherAdminPermissions = $this->otherAdminPermissionCount();
        $rolePermissionCount = DB::table('role_permissions')->count();
        $userPermissionCount = DB::table('user_permissions')->count();

        $this->migration()->up();

        foreach ($this->markerUuids as $slug => $uuid) {
            $row = DB::table('permissions')
                ->where('portal_id', $this->adminPortalId)
                ->where('slug', $slug)
                ->first();

            $this->assertNotNull($row, $slug.' missing');
            $this->assertSame($uuid, $row->uuid);
            $this->assertSame('Reports', $row->module);
            $this->assertSame('Report & Analytics', $row->group);
            $this->assertNull($row->deleted_at);
            $this->assertFalse(DB::table('role_permissions')->where('permission_id', $row->id)->exists());
        }

        $this->assertSame($otherAdminPermissions, $this->otherAdminPermissionCount());
        $this->assertSame($rolePermissionCount, DB::table('role_permissions')->count());
        $this->assertSame($userPermissionCount, DB::table('user_permissions')->count());
        $this->assertFalse(
            DB::table('permissions')
                ->whereIn('slug', array_keys($this->markerUuids))
                ->where('portal_id', '!=', $this->adminPortalId)
                ->whereIn('uuid', array_values($this->markerUuids))
                ->exists()
        );
    }

    public function test_up_is_idempotent(): void
    {
        $this->migration()->up();
        $this->migration()->up();

        foreach (array_keys($this->markerUuids) as $slug) {
            $this->assertSame(1, DB::table('permissions')
                ->where('portal_id', $this->adminPortalId)
                ->where('slug', $slug)
                ->count());
        }
    }

    public function test_down_removes_only_rows_created_by_this_migration_and_their_grants(): void
    {
        $this->migration()->up();

        $created = DB::table('permissions')
            ->where('portal_id', $this->adminPortalId)
            ->where('slug', 'reports.delivery-services')
            ->first();
        $roleId = (int) DB::table('roles')->where('portal_id', $this->adminPortalId)->value('id');
        DB::table('role_permissions')->insert([
            'role_id' => $roleId,
            'permission_id' => $created->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $otherAdminPermissions = $this->otherAdminPermissionCount();

        $this->migration()->down();

        $this->assertFalse(DB::table('permissions')
            ->where('portal_id', $this->adminPortalId)
            ->whereIn('slug', array_keys($this->markerUuids))
            ->exists());
        $this->assertFalse(DB::table('role_permissions')->where('permission_id', $created->id)->exists());
        $this->assertSame($otherAdminPermissions, $this->otherAdminPermissionCount());

        $this->migration()->down();
        $this->assertSame($otherAdminPermissions, $this->otherAdminPermissionCount());
    }

    public function test_pre_existing_permissions_are_reused_and_survive_rollback(): void
    {
        $preExistingId = DB::table('permissions')->insertGetId([
            'uuid' => 'PREEXIST01',
            'portal_id' => $this->adminPortalId,
            'module' => 'Reports',
            'group' => 'Report & Analytics',
            'name' => 'View Reports',
            'slug' => 'reports.view',
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->migration()->up();

        $this->assertSame(1, DB::table('permissions')
            ->where('portal_id', $this->adminPortalId)
            ->where('slug', 'reports.view')
            ->count());
        $this->assertSame('PREEXIST01', DB::table('permissions')->where('id', $preExistingId)->value('uuid'));

        $this->migration()->down();

        $this->assertTrue(DB::table('permissions')->where('id', $preExistingId)->exists());
        $this->assertFalse(DB::table('permissions')
            ->where('portal_id', $this->adminPortalId)
            ->where('slug', 'reports.delivery-services')
            ->exists());
    }

    public function test_soft_deleted_permission_is_left_untouched(): void
    {
        $softDeletedId = DB::table('permissions')->insertGetId([
            'uuid' => 'SOFTDEL001',
            'portal_id' => $this->adminPortalId,
            'module' => 'Reports',
            'group' => 'Report & Analytics',
            'name' => 'View Delivery Services Report',
            'slug' => 'reports.delivery-services',
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
            'deleted_at' => now(),
        ]);

        $this->migration()->up();

        $row = DB::table('permissions')->where('id', $softDeletedId)->first();
        $this->assertNotNull($row->deleted_at);
        $this->assertSame(1, DB::table('permissions')
            ->where('portal_id', $this->adminPortalId)
            ->where('slug', 'reports.delivery-services')
            ->count());
        $this->assertTrue(DB::table('permissions')
            ->where('portal_id', $this->adminPortalId)
            ->where('slug', 'reports.view')
            ->where('uuid', 'RPTVIEW0A1')
            ->exists());

        $this->migration()->down();

        $this->assertTrue(DB::table('permissions')->where('id', $softDeletedId)->exists());
    }

    private function otherAdminPermissionCount(): int
    {
        return DB::table('permissions')
            ->where('portal_id', $this->adminPortalId)
            ->whereNotIn('slug', array_keys($this->markerUuids))
            ->count();
    }

    private function migration(): object
    {
        return require database_path(self::MIGRATION);
    }
}
