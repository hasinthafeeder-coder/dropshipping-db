<?php

namespace Tests\Feature\Integration;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class IntegrationRegistryMigrationTest extends TestCase
{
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
    }

    public function test_integration_registry_migrations_are_additive_and_create_expected_tables(): void
    {
        $files = [
            '2026_11_28_120000_create_integration_clients_table.php',
            '2026_11_28_120001_create_integration_grants_table.php',
            '2026_11_28_120002_create_integration_audit_events_table.php',
            '2026_11_28_120003_create_integration_request_nonces_table.php',
        ];

        foreach ($files as $file) {
            $migration = require database_path('migrations/'.$file);
            $migration->up();
        }

        $this->assertTrue(Schema::hasTable('integration_clients'));
        $this->assertTrue(Schema::hasTable('integration_grants'));
        $this->assertTrue(Schema::hasTable('integration_audit_events'));
        $this->assertTrue(Schema::hasTable('integration_request_nonces'));

        $this->assertTrue(Schema::hasColumns('integration_clients', [
            'uuid', 'provider', 'environment_namespace', 'secret_hash', 'status',
        ]));
        $this->assertTrue(Schema::hasColumns('integration_grants', [
            'uuid', 'company_id', 'grant_token_hash', 'active_company_guard', 'catalog_principal_user_id',
        ]));
        $this->assertTrue(Schema::hasColumns('integration_request_nonces', [
            'integration_client_id', 'nonce', 'expires_at',
        ]));

        // Idempotent re-run must not throw.
        foreach ($files as $file) {
            $migration = require database_path('migrations/'.$file);
            $migration->up();
        }

        $this->assertTrue(Schema::hasTable('integration_clients'));
    }
}
