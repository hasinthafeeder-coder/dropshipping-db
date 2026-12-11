<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Courier Order Follow-up & Dispute Ticket System roles and permissions.
 *
 * - Dedicated restricted `courier` role in ADMIN portal with courier ticket permissions only.
 * - Admin Courier User management & ticket oversight permissions.
 * - Reseller Order Follow-up / Courier Ticket permissions.
 */
return new class extends Migration
{
    /**
     * @var list<array{0: string, 1: string, 2: string, 3: string}>
     */
    private array $adminManagementPermissions = [
        ['Courier Management', 'Courier Users', 'View Courier Users', 'courier_users.view'],
        ['Courier Management', 'Courier Users', 'Create Courier Users', 'courier_users.create'],
        ['Courier Management', 'Courier Users', 'Update Courier Users', 'courier_users.update'],
        ['Courier Management', 'Courier Users', 'Activate Courier Users', 'courier_users.activate'],
        ['Courier Management', 'Courier Users', 'Deactivate Courier Users', 'courier_users.deactivate'],
        ['Courier Tickets', 'Courier Tickets', 'View All Courier Tickets (Admin)', 'courier_tickets.admin.view'],
        ['Courier Tickets', 'Courier Tickets', 'Administrative Ticket Closure', 'courier_tickets.admin.close'],
    ];

    /**
     * @var list<array{0: string, 1: string, 2: string, 3: string}>
     */
    private array $courierRolePermissions = [
        ['Courier Tickets', 'Courier Tickets', 'View Assigned Courier Tickets', 'courier_tickets.view'],
        ['Courier Tickets', 'Courier Tickets', 'Update Assigned Courier Tickets', 'courier_tickets.update'],
        ['Courier Tickets', 'Courier Tickets', 'Propose Ticket Resolution', 'courier_tickets.resolve'],
    ];

    /**
     * @var list<array{0: string, 1: string, 2: string, 3: string}>
     */
    private array $resellerPermissions = [
        ['Orders', 'Order Follow-ups', 'View Order Follow-up Tickets', 'courier_tickets.view'],
        ['Orders', 'Order Follow-ups', 'Report Order Issue', 'courier_tickets.create'],
        ['Orders', 'Order Follow-ups', 'Respond to Ticket Resolution', 'courier_tickets.respond'],
    ];

    public function up(): void
    {
        $now = now();

        $courierRoleId = $this->ensureRole(
            'ADMIN',
            'courier',
            'Courier User',
            'Restricted courier portal user with access solely to tickets for their assigned courier service.',
            $now,
        );

        $courierPermIds = $this->seedPermissions('ADMIN', $this->courierRolePermissions, $now);
        if ($courierRoleId !== null) {
            $this->grantPermissionsToRole($courierRoleId, $courierPermIds, $now);
        }

        $adminMgmtPermIds = $this->seedPermissions('ADMIN', $this->adminManagementPermissions, $now);
        foreach (['super-admin', 'manager'] as $roleSlug) {
            $roleId = $this->findRoleId('ADMIN', $roleSlug);
            if ($roleId !== null) {
                $this->grantPermissionsToRole($roleId, $adminMgmtPermIds, $now);
            }
        }

        $resellerPermIds = $this->seedPermissions('RESELLER', $this->resellerPermissions, $now);
        foreach (['owner', 'admin', 'manager'] as $roleSlug) {
            $roleId = $this->findRoleId('RESELLER', $roleSlug);
            if ($roleId !== null) {
                $this->grantPermissionsToRole($roleId, $resellerPermIds, $now);
            }
        }
    }

    public function down(): void
    {
        $adminPortalId = DB::table('portals')->where('code', 'ADMIN')->value('id');
        if ($adminPortalId) {
            $slugs = array_merge(
                array_column($this->adminManagementPermissions, 3),
                array_column($this->courierRolePermissions, 3),
            );
            $permissionIds = DB::table('permissions')
                ->where('portal_id', $adminPortalId)
                ->whereIn('slug', $slugs)
                ->pluck('id');

            if ($permissionIds->isNotEmpty()) {
                DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
                DB::table('permissions')->whereIn('id', $permissionIds)->delete();
            }

            DB::table('roles')
                ->where('portal_id', $adminPortalId)
                ->where('slug', 'courier')
                ->delete();
        }

        $resellerPortalId = DB::table('portals')->where('code', 'RESELLER')->value('id');
        if ($resellerPortalId) {
            $slugs = array_column($this->resellerPermissions, 3);
            $permissionIds = DB::table('permissions')
                ->where('portal_id', $resellerPortalId)
                ->whereIn('slug', $slugs)
                ->pluck('id');

            if ($permissionIds->isNotEmpty()) {
                DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
                DB::table('permissions')->whereIn('id', $permissionIds)->delete();
            }
        }
    }

    private function ensureRole(
        string $portalCode,
        string $slug,
        string $name,
        string $description,
        mixed $now,
    ): ?int {
        $portalId = DB::table('portals')->where('code', $portalCode)->value('id');
        if (! $portalId) {
            return null;
        }

        $existing = DB::table('roles')
            ->where('portal_id', $portalId)
            ->where('slug', $slug)
            ->whereNull('deleted_at')
            ->value('id');

        if ($existing) {
            return (int) $existing;
        }

        return (int) DB::table('roles')->insertGetId([
            'uuid' => strtoupper(Str::random(10)),
            'portal_id' => $portalId,
            'company_id' => null,
            'name' => $name,
            'slug' => $slug,
            'description' => $description,
            'is_system' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function findRoleId(string $portalCode, string $slug): ?int
    {
        $portalId = DB::table('portals')->where('code', $portalCode)->value('id');
        if (! $portalId) {
            return null;
        }

        $id = DB::table('roles')
            ->where('portal_id', $portalId)
            ->where('slug', $slug)
            ->whereNull('deleted_at')
            ->value('id');

        return $id ? (int) $id : null;
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string, 3: string}>  $definitions
     * @return list<int>
     */
    private function seedPermissions(string $portalCode, array $definitions, mixed $now): array
    {
        $portalId = DB::table('portals')->where('code', $portalCode)->value('id');
        if (! $portalId) {
            return [];
        }

        $maxSort = (int) DB::table('permissions')
            ->where('portal_id', $portalId)
            ->max('sort_order');

        $ids = [];
        foreach ($definitions as [$module, $group, $name, $slug]) {
            $existingId = DB::table('permissions')
                ->where('portal_id', $portalId)
                ->where('slug', $slug)
                ->whereNull('deleted_at')
                ->value('id');

            if ($existingId) {
                $ids[] = (int) $existingId;

                continue;
            }

            $maxSort += 10;
            $ids[] = (int) DB::table('permissions')->insertGetId([
                'uuid' => strtoupper(Str::random(10)),
                'portal_id' => $portalId,
                'module' => $module,
                'group' => $group,
                'name' => $name,
                'slug' => $slug,
                'description' => null,
                'sort_order' => $maxSort,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        return $ids;
    }

    /**
     * @param  list<int>  $permissionIds
     */
    private function grantPermissionsToRole(int $roleId, array $permissionIds, mixed $now): void
    {
        foreach ($permissionIds as $permissionId) {
            DB::table('role_permissions')->insertOrIgnore([
                'role_id' => $roleId,
                'permission_id' => $permissionId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
};
