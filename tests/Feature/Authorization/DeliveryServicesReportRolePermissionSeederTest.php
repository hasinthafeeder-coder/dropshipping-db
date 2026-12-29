<?php

namespace Tests\Feature\Authorization;

use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Feeder\Core\Models\Permission;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\Role;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use Tests\TestCase;

/**
 * Isolated coverage that RolePermissionSeeder never auto-grants the admin
 * Report & Analytics permissions.
 *
 * Prefer SQLite :memory:; otherwise use a dedicated MySQL database.
 * Never targets the shared dropshipping database.
 */
class DeliveryServicesReportRolePermissionSeederTest extends TestCase
{
    private const ISOLATED_MYSQL_DATABASE = 'dropshipping_report_role_permission_test';

    /**
     * @var list<string>
     */
    private array $reportSlugs = [
        'reports.view',
        'reports.delivery-services',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureIsolatedDatabase();
        $this->createIsolatedAuthSchema();
        $this->seedMinimalPortalsAndRoles();
    }

    public function test_role_seeder_does_not_grant_report_permissions_to_any_admin_role(): void
    {
        $this->seed(PermissionSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $adminPortalId = $this->adminPortalId();
        $reportIds = $this->reportPermissionIds();

        $this->assertCount(count($this->reportSlugs), $reportIds);
        $this->assertFalse(DB::table('role_permissions')->whereIn('permission_id', $reportIds)->exists());

        $superAdmin = $this->adminRole('super-admin');
        $expected = Permission::query()
            ->where('portal_id', $adminPortalId)
            ->whereNotIn('slug', $this->reportSlugs)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->sort()
            ->values()
            ->all();

        $this->assertNotEmpty($expected);
        $this->assertSame($expected, $this->grantedIds($superAdmin));
    }

    public function test_reseeding_keeps_an_existing_super_admin_report_grant_without_adding_the_other(): void
    {
        $this->seed(PermissionSeeder::class);

        $superAdmin = $this->adminRole('super-admin');
        $deliveryServicesId = (int) Permission::query()
            ->where('portal_id', $this->adminPortalId())
            ->where('slug', 'reports.delivery-services')
            ->value('id');

        DB::table('role_permissions')->insert([
            'role_id' => $superAdmin->id,
            'permission_id' => $deliveryServicesId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->seed(RolePermissionSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $granted = $this->grantedIds($superAdmin);
        $reportIds = $this->reportPermissionIds();

        $this->assertContains($deliveryServicesId, $granted);
        $this->assertSame([$deliveryServicesId], array_values(array_intersect($granted, $reportIds)));
        $this->assertSame(1, DB::table('role_permissions')
            ->where('role_id', $superAdmin->id)
            ->where('permission_id', $deliveryServicesId)
            ->count());
    }

    public function test_manager_defaults_are_unchanged_and_exclude_report_permissions(): void
    {
        $this->seed(PermissionSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $assigned = DB::table('role_permissions')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('role_permissions.role_id', $this->adminRole('manager')->id)
            ->pluck('permissions.slug')
            ->all();

        $this->assertContains('dashboard.view', $assigned);
        $this->assertContains('settlements.resellers.view', $assigned);
        foreach ($this->reportSlugs as $slug) {
            $this->assertNotContains($slug, $assigned);
        }
    }

    private function adminPortalId(): int
    {
        return (int) Portal::where('code', 'ADMIN')->value('id');
    }

    private function adminRole(string $slug): Role
    {
        return Role::query()
            ->where('portal_id', $this->adminPortalId())
            ->where('slug', $slug)
            ->firstOrFail();
    }

    /**
     * @return list<int>
     */
    private function reportPermissionIds(): array
    {
        return Permission::query()
            ->where('portal_id', $this->adminPortalId())
            ->whereIn('slug', $this->reportSlugs)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * @return list<int>
     */
    private function grantedIds(Role $role): array
    {
        return DB::table('role_permissions')
            ->where('role_id', $role->id)
            ->pluck('permission_id')
            ->map(static fn ($id): int => (int) $id)
            ->sort()
            ->values()
            ->all();
    }

    private function configureIsolatedDatabase(): void
    {
        if (extension_loaded('pdo_sqlite')) {
            config([
                'database.default' => 'sqlite',
                'database.connections.sqlite.database' => ':memory:',
                'database.connections.sqlite.prefix' => '',
                'database.connections.sqlite.foreign_key_constraints' => true,
            ]);
            DB::purge('sqlite');
            DB::reconnect('sqlite');

            $this->assertSame(':memory:', (string) config('database.connections.sqlite.database'));

            return;
        }

        $this->ensureIsolatedMysqlDatabaseExists();

        config([
            'database.default' => 'mysql',
            'database.connections.mysql.url' => null,
            'database.connections.mysql.host' => env('DB_HOST', '127.0.0.1'),
            'database.connections.mysql.port' => env('DB_PORT', '3306'),
            'database.connections.mysql.database' => self::ISOLATED_MYSQL_DATABASE,
            'database.connections.mysql.username' => env('DB_USERNAME', 'root'),
            'database.connections.mysql.password' => env('DB_PASSWORD', 'admin'),
        ]);
        DB::purge('mysql');
        DB::reconnect('mysql');

        $this->assertSame(
            self::ISOLATED_MYSQL_DATABASE,
            (string) config('database.connections.mysql.database')
        );
        $this->assertNotSame('dropshipping', (string) config('database.connections.mysql.database'));
    }

    private function ensureIsolatedMysqlDatabaseExists(): void
    {
        $host = (string) env('DB_HOST', '127.0.0.1');
        $port = (string) env('DB_PORT', '3306');
        $username = (string) env('DB_USERNAME', 'root');
        $password = (string) env('DB_PASSWORD', 'admin');

        $pdo = new PDO(
            "mysql:host={$host};port={$port}",
            $username,
            $password,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );

        $database = self::ISOLATED_MYSQL_DATABASE;
        $pdo->exec(
            "CREATE DATABASE IF NOT EXISTS `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
        );
    }

    private function createIsolatedAuthSchema(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('users');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('portals');
        Schema::enableForeignKeyConstraints();

        Schema::create('portals', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 10)->nullable();
            $table->string('code')->nullable();
            $table->string('name')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 10)->nullable();
            $table->unsignedBigInteger('portal_id');
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('name')->nullable();
            $table->string('slug')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_system')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('role_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 10)->nullable();
            $table->unsignedBigInteger('portal_id');
            $table->string('module')->nullable();
            $table->string('group')->nullable();
            $table->string('name')->nullable();
            $table->string('slug')->nullable();
            $table->text('description')->nullable();
            $table->unsignedInteger('sort_order')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('permission_id');
            $table->timestamps();
            $table->unique(['role_id', 'permission_id']);
        });
    }

    private function seedMinimalPortalsAndRoles(): void
    {
        foreach ([
            ['ADMIN', 'Admin'],
            ['RESELLER', 'Reseller'],
            ['SUPPLIER', 'Supplier'],
        ] as [$code, $name]) {
            DB::table('portals')->insert([
                'uuid' => strtoupper(substr($code, 0, 10)),
                'code' => $code,
                'name' => $name,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->seed(RoleSeeder::class);
    }
}
