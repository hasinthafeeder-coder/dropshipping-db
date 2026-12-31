<?php

namespace Tests\Feature\Integration;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use Tests\TestCase;

class BizBotIntegrationMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureIsolatedDatabase();

        config([
            'database.default' => 'mysql',
            'database.connections.mysql.url' => null,
            'database.connections.mysql.host' => '127.0.0.1',
            'database.connections.mysql.port' => '3306',
            'database.connections.mysql.database' => 'dropshipping_bizbot_integration_test',
            'database.connections.mysql.username' => 'root',
            'database.connections.mysql.password' => 'admin',
        ]);
        DB::purge('mysql');
        DB::reconnect('mysql');
    }

    public function test_bizbot_migrations_are_additive_and_idempotent(): void
    {
        $files = [
            '2026_12_31_180000_create_integration_reseller_credentials_table.php',
            '2026_12_31_180001_create_integration_order_submissions_table.php',
            '2026_12_31_180002_create_integration_webhook_endpoints_table.php',
            '2026_12_31_180003_create_integration_outbox_events_table.php',
            '2026_12_31_180004_create_integration_catalog_sync_items_table.php',
            '2026_12_31_180005_add_bizbot_integration_permissions.php',
        ];

        foreach ($files as $file) {
            $migration = require database_path('migrations/'.$file);
            $migration->up();
        }

        $this->assertTrue(Schema::hasTable('integration_reseller_credentials'));
        $this->assertTrue(Schema::hasTable('integration_order_submissions'));
        $this->assertTrue(Schema::hasTable('integration_webhook_endpoints'));
        $this->assertTrue(Schema::hasTable('integration_outbox_events'));
        $this->assertTrue(Schema::hasTable('integration_catalog_sync_items'));

        foreach ($files as $file) {
            $migration = require database_path('migrations/'.$file);
            $migration->up();
        }

        $this->assertTrue(Schema::hasColumns('integration_order_submissions', [
            'integration_grant_id',
            'idempotency_key',
            'request_fingerprint',
            'external_order_id',
        ]));
    }

    private function ensureIsolatedDatabase(): void
    {
        $admin = new PDO('mysql:host=127.0.0.1;port=3306', 'root', 'admin', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $admin->exec('CREATE DATABASE IF NOT EXISTS dropshipping_bizbot_integration_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

        $source = new PDO('mysql:host=127.0.0.1;port=3306;dbname=dropshipping', 'root', 'admin', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $target = new PDO('mysql:host=127.0.0.1;port=3306;dbname=dropshipping_bizbot_integration_test', 'root', 'admin', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);

        if ($target->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) === []) {
            $target->exec('SET FOREIGN_KEY_CHECKS=0');
            foreach ($source->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
                $create = $source->query('SHOW CREATE TABLE `'.$table.'`')->fetch(PDO::FETCH_ASSOC);
                if (! empty($create['Create Table'])) {
                    $target->exec($create['Create Table']);
                }
            }
            $target->exec('SET FOREIGN_KEY_CHECKS=1');
        }

        $lookupTables = ['portals', 'permissions', 'roles', 'role_permissions'];
        $target->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ($lookupTables as $table) {
            $exists = $source->query("SHOW TABLES LIKE '".$table."'")->fetchColumn();
            if ($exists === false) {
                continue;
            }
            $count = (int) $target->query('SELECT COUNT(*) FROM `'.$table.'`')->fetchColumn();
            if ($count > 0) {
                continue;
            }
            $target->exec('INSERT INTO `dropshipping_bizbot_integration_test`.`'.$table.'` SELECT * FROM `dropshipping`.`'.$table.'`');
        }
        $target->exec('SET FOREIGN_KEY_CHECKS=1');
    }
}
