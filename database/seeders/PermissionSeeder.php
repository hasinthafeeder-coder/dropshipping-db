<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Feeder\Core\Models\Permission;
use Feeder\Core\Models\Portal;
use Feeder\Core\Services\UuidService;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        $portals = Portal::pluck('id', 'code');

        $permissions = [

            'ADMIN' => [

                [
                    'module' => 'Dashboard',
                    'group' => 'Dashboard',
                    'permissions' => [
                        ['View Dashboard', 'dashboard.view'],
                    ],
                ],

                [
                    'module' => 'Users',
                    'group' => 'Resellers',
                    'permissions' => [
                        ['View Resellers', 'resellers.view'],
                        ['Approve Resellers', 'resellers.approve'],
                        ['Reject Resellers', 'resellers.reject'],
                        ['Suspend Resellers', 'resellers.suspend'],
                        ['Update Reseller Financial Settings', 'resellers.financial.update'],
                        ['Update Introducer Bonus Target Exception', 'resellers.introducer_bonus_exception.update'],
                        ['Review Monthly Target Fine Receipts', 'resellers.monthly_target_fine.review'],
                        ['Update Reseller Markets', 'resellers.markets.update'],
                        ['Assign Reseller Suppliers', 'resellers.suppliers.assign'],
                    ],
                ],

                [
                    'module' => 'Users',
                    'group' => 'Suppliers',
                    'permissions' => [
                        ['View Suppliers', 'suppliers.view'],
                        ['Approve Suppliers', 'suppliers.approve'],
                        ['Reject Suppliers', 'suppliers.reject'],
                        ['Suspend Suppliers', 'suppliers.suspend'],
                        ['View Supplier Courier Accounts', 'suppliers.courier_accounts.view'],
                        ['Create Supplier Courier Accounts', 'suppliers.courier_accounts.create'],
                        ['Update Supplier Courier Accounts', 'suppliers.courier_accounts.update'],
                        ['Activate Supplier Courier Accounts', 'suppliers.courier_accounts.activate'],
                        ['Test Supplier Courier Connections', 'suppliers.courier_accounts.test'],
                    ],
                ],

                [
                    'module' => 'Companies',
                    'group' => 'Company Management',
                    'permissions' => [
                        ['View Companies', 'companies.view'],
                        ['Create Companies', 'companies.create'],
                        ['Update Companies', 'companies.update'],
                        ['Approve Companies', 'companies.approve'],
                        ['Reject Companies', 'companies.reject'],
                        ['Suspend Companies', 'companies.suspend'],
                    ],
                ],

                [
                    'module' => 'Roles',
                    'group' => 'Role Management',
                    'permissions' => [
                        ['View Roles', 'roles.view'],
                        ['Create Roles', 'roles.create'],
                        ['Update Roles', 'roles.update'],
                        ['Delete Roles', 'roles.delete'],
                    ],
                ],

                [
                    'module' => 'Permissions',
                    'group' => 'Permission Management',
                    'permissions' => [
                        ['View Permissions', 'permissions.view'],
                        ['Update Permissions', 'permissions.update'],
                    ],
                ],

                [
                    'module' => 'Employees',
                    'group' => 'Employee Management',
                    'permissions' => [
                        ['View Employees', 'employees.view'],
                        ['Create Employees', 'employees.create'],
                        ['Update Employees', 'employees.update'],
                        ['Activate Employees', 'employees.activate'],
                        ['Deactivate Employees', 'employees.deactivate'],
                        ['Update Employee Permissions', 'employees.permissions.update'],
                    ],
                ],

                [
                    'module' => 'Team',
                    'group' => 'Team Structure',
                    'permissions' => [
                        ['View Team Structure', 'team.structure.view'],
                    ],
                ],

                [
                    'module' => 'Referral',
                    'group' => 'Referral Management',
                    'permissions' => [
                        ['Activate Referral Link', 'referrals.activate'],
                        ['Deactivate Referral Link', 'referrals.deactivate'],
                    ],
                ],

                [
                    'module' => 'Products',
                    'group' => 'Product Categories',
                    'permissions' => [
                        ['View Product Categories', 'product_categories.view'],
                        ['Create Product Categories', 'product_categories.create'],
                        ['Update Product Categories', 'product_categories.update'],
                        ['Delete Product Categories', 'product_categories.delete'],
                    ],
                ],

                [
                    'module' => 'Products',
                    'group' => 'Products',
                    'permissions' => [
                        ['View Products', 'products.view'],
                        ['Create Products', 'products.create'],
                        ['Update Products', 'products.update'],
                        ['Delete Products', 'products.delete'],
                    ],
                ],

                [
                    'module' => 'Products',
                    'group' => 'Product Approval',
                    'permissions' => [
                        ['Review Products', 'products.review'],
                        ['Approve Products', 'products.approve'],
                        ['Reject Products', 'products.reject'],
                    ],
                ],

                [
                    'module' => 'Inventory',
                    'group' => 'Stock',
                    'permissions' => [
                        ['View Stock', 'stock.view'],
                    ],
                ],

                [
                    'module' => 'Settings',
                    'group' => 'Financial Settings',
                    'permissions' => [
                        ['View Financial Settings', 'settings.view'],
                        ['Update Financial Settings', 'settings.financial.update'],
                    ],
                ],

                [
                    'module' => 'Finance',
                    'group' => 'Expenses',
                    'permissions' => [
                        ['View Expenses', 'expenses.view'],
                        ['Create Expenses', 'expenses.create'],
                        ['Void Expenses', 'expenses.void'],
                    ],
                ],

                [
                    'module' => 'Finance',
                    'group' => 'Financial Overview',
                    'permissions' => [
                        ['View Financial Overview', 'finance.overview.view'],
                    ],
                ],

                [
                    'module' => 'Orders',
                    'group' => 'Orders',
                    'permissions' => [
                        ['View Orders', 'orders.view'],
                        ['Update Order Status', 'orders.status.update'],
                        ['Bulk Delivery Update', 'orders.bulk-delivery-update'],
                        ['Bulk Remind Orders Update', 'orders.bulk-remind-update'],
                        ['Orders Overview', 'orders.overview'],
                        ['Orders Overview Suppliers', 'orders.overview.suppliers'],
                        ['Orders Overview Resellers', 'orders.overview.resellers'],
                        ['Review Order Payments', 'orders.payment.review'],
                        ['Approve Order Payments', 'orders.payment.approve'],
                        ['Reject Order Payments', 'orders.payment.reject'],
                    ],
                ],

                [
                    'module' => 'Customers',
                    'group' => 'Customers',
                    'permissions' => [
                        ['View Customer CRIB', 'customers.crib.view'],
                        ['View Customer Bans', 'customers.bans.view'],
                        ['Create Customer Bans', 'customers.bans.create'],
                        ['Lift Customer Bans', 'customers.bans.lift'],
                    ],
                ],

                [
                    'module' => 'Settlements',
                    'group' => 'Supplier Settlement',
                    'permissions' => [
                        ['View Supplier Settlements', 'settlements.suppliers.view'],
                        ['Generate Supplier Settlement Batches', 'settlements.suppliers.generate'],
                        ['Lock Supplier Settlement Batches', 'settlements.suppliers.lock'],
                        ['Prepare Supplier Settlement Bank Exports', 'settlements.suppliers.bank_exports.prepare'],
                        ['Record Supplier Settlement Payments', 'settlements.suppliers.payments.record'],
                    ],
                ],

                [
                    'module' => 'Settlements',
                    'group' => 'Reseller Settlement',
                    'permissions' => [
                        ['View Reseller Settlements', 'settlements.resellers.view'],
                        ['Generate Reseller Settlement Batches', 'settlements.resellers.generate'],
                        ['Lock Reseller Settlement Batches', 'settlements.resellers.lock'],
                        ['View Reseller Settlement Payments', 'settlements.resellers.payments.view'],
                        ['Record Reseller Settlement Payments', 'settlements.resellers.payments.record'],
                    ],
                ],

                [
                    'module' => 'Settlements',
                    'group' => 'Introducer Bonus',
                    'permissions' => [
                        ['View Introducer Bonus Settlements', 'settlements.introducer_bonus.view'],
                        ['Generate Introducer Bonus Settlements', 'settlements.introducer_bonus.generate'],
                        ['Record Introducer Bonus Payments', 'settlements.introducer_bonus.payments.record'],
                    ],
                ],

                // Also registered by migration 2026_12_25_120000 with fixed uuid markers.
                // Running this seeder replaces those uuids, after which that migration's
                // down() no longer recognizes these rows and leaves them in place.
                [
                    'module' => 'Reports',
                    'group' => 'Report & Analytics',
                    'permissions' => [
                        ['View Reports', 'reports.view'],
                        ['View Delivery Services Report', 'reports.delivery-services'],
                    ],
                ],

            ],

            'RESELLER' => [

                [
                    'module' => 'Dashboard',
                    'group' => 'Dashboard',
                    'permissions' => [
                        ['View Dashboard', 'dashboard.view'],
                    ],
                ],

                [
                    'module' => 'Team',
                    'group' => 'Team Structure',
                    'permissions' => [
                        ['View Team Structure', 'team.structure.view'],
                    ],
                ],

                [
                    'module' => 'Products',
                    'group' => 'Products',
                    'permissions' => [
                        ['View Products', 'products.view'],
                    ],
                ],

                [
                    'module' => 'Call Center',
                    'group' => 'Agents',
                    'permissions' => [
                        ['View Call Center Agents', 'call_center.agents.view'],
                        ['Create Call Center Agents', 'call_center.agents.create'],
                        ['Update Call Center Agents', 'call_center.agents.update'],
                        ['Activate Call Center Agents', 'call_center.agents.activate'],
                        ['Deactivate Call Center Agents', 'call_center.agents.deactivate'],
                        ['Update Call Center Agent Commission', 'call_center.agents.commission.update'],
                        ['Update Call Center Agent Permissions', 'call_center.agents.permissions.update'],
                    ],
                ],

                [
                    'module' => 'Orders',
                    'group' => null,
                    'permissions' => [
                        ['View Orders', 'orders.view'],
                        ['Create Orders', 'orders.create'],
                        ['Update Orders', 'orders.update'],
                        ['Update Order Status', 'orders.status.update'],
                        ['Assign Order CCA', 'orders.cca.assign'],
                        ['Create Order Comments', 'orders.comments.create'],
                        ['Update Order Discount', 'orders.discount.update'],
                        ['Book Order Shipment', 'orders.shipment.book'],
                    ],
                ],

                [
                    'module' => 'Customers',
                    'group' => 'Customers',
                    'permissions' => [
                        ['View Customers', 'customers.view'],
                        ['View Customer Bans', 'customers.bans.view'],
                        ['Create Customer Bans', 'customers.bans.create'],
                        ['Lift Customer Bans', 'customers.bans.lift'],
                    ],
                ],

            ],

            'SUPPLIER' => [

                [
                    'module' => 'Dashboard',
                    'group' => 'Dashboard',
                    'permissions' => [
                        ['View Dashboard', 'dashboard.view'],
                    ],
                ],

                [
                    'module' => 'Finance',
                    'group' => 'Financial Overview',
                    'permissions' => [
                        ['View Financial Overview', 'finance.overview.view'],
                    ],
                ],

                [
                    'module' => 'Employees',
                    'group' => 'Employee Management',
                    'permissions' => [
                        ['View Employees', 'employees.view'],
                        ['Create Employees', 'employees.create'],
                        ['Update Employees', 'employees.update'],
                        ['Activate Employees', 'employees.activate'],
                        ['Deactivate Employees', 'employees.deactivate'],
                        ['Update Employee Permissions', 'employees.permissions.update'],
                    ],
                ],

                [
                    'module' => 'Products',
                    'group' => 'Products',
                    'permissions' => [
                        ['View Products', 'products.view'],
                        ['Create Products', 'products.create'],
                        ['Update Products', 'products.update'],
                        ['Delete Products', 'products.delete'],
                    ],
                ],

                [
                    'module' => 'Inventory',
                    'group' => 'GRNs',
                    'permissions' => [
                        ['View GRNs', 'grns.view'],
                        ['Create GRNs', 'grns.create'],
                        ['Update GRNs', 'grns.update'],
                        ['Delete GRNs', 'grns.delete'],
                    ],
                ],

                [
                    'module' => 'Inventory',
                    'group' => 'Stock',
                    'permissions' => [
                        ['View Stock', 'stock.view'],
                    ],
                ],

                [
                    'module' => 'Orders',
                    'group' => 'Orders',
                    'permissions' => [
                        ['View Orders', 'orders.view'],
                        ['Send Orders to Print', 'orders.send-to-print'],
                        ['Print Orders', 'orders.print'],
                        ['Send Orders to Packing', 'orders.send-to-packing'],
                        ['Pack Orders', 'orders.pack'],
                        ['Return Orders', 'orders.return'],
                        ['Cancel Orders', 'orders.cancel'],
                    ],
                ],

            ],

        ];

        foreach ($permissions as $portalCode => $modules) {

            $sortOrder = 10;

            foreach ($modules as $module) {

                foreach ($module['permissions'] as [$name, $slug]) {

                    Permission::updateOrCreate(

                        [
                            'portal_id' => $portals[$portalCode],
                            'slug' => $slug,
                        ],

                        [
                            'uuid' => UuidService::generate(),
                            'module' => $module['module'],
                            'group' => $module['group'],
                            'name' => $name,
                            'description' => null,
                            'sort_order' => $sortOrder,
                        ]

                    );

                    $sortOrder += 10;
                }
            }
        }
    }
}
