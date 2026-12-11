<?php

namespace Tests\Feature\Authorization;

use Feeder\Core\Models\Permission;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\Role;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SelloraIntegrationPermissionFoundationTest extends TestCase
{
    /**
     * @var list<string>
     */
    private array $slugs = [
        'integrations.sellora.view',
        'integrations.sellora.manage',
    ];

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

        $this->assertNotNull(Portal::where('code', 'RESELLER')->value('id'));

        $migration = require database_path('migrations/2026_11_28_120004_add_sellora_integration_permissions.php');
        $migration->up();
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        parent::tearDown();
    }

    public function test_reseller_sellora_permissions_exist_and_are_assigned_to_owner(): void
    {
        $resellerPortalId = (int) Portal::where('code', 'RESELLER')->value('id');

        $role = Role::query()
            ->where('portal_id', $resellerPortalId)
            ->where('slug', 'owner')
            ->whereNull('deleted_at')
            ->first();

        $this->assertNotNull($role);

        foreach ($this->slugs as $slug) {
            $permission = Permission::query()
                ->where('portal_id', $resellerPortalId)
                ->where('slug', $slug)
                ->whereNull('deleted_at')
                ->first();

            $this->assertNotNull($permission, $slug.' missing for RESELLER');

            $this->assertTrue(
                DB::table('role_permissions')
                    ->where('role_id', $role->id)
                    ->where('permission_id', $permission->id)
                    ->exists(),
                $slug.' not assigned to RESELLER owner'
            );
        }
    }
}
