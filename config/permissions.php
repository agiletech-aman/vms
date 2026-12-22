<?php

/*
|--------------------------------------------------------------------------
| Permission catalogue
|--------------------------------------------------------------------------
| Every action in the app, grouped by module. `roles` are the defaults that
| RolePermissionSeeder gives each role (superadmin always gets everything).
| After seeding, a superadmin can change any role on the Roles & Permissions
| page; re-running the seeder resets roles to these defaults.
|
| Roles: admin, region_officer (ro), warehouse_officer (wo), user.
*/

$all   = ['admin', 'region_officer', 'warehouse_officer'];
$staff = ['admin', 'region_officer', 'warehouse_officer', 'user'];

return [

    'dashboard' => [
        'label' => 'Dashboard',
        'permissions' => [
            'view_dashboard'         => ['View dashboard', $staff],
            'view_dashboard_stats'   => ['View dashboard stats / NMS strip', $all],
        ],
    ],

    'users' => [
        'label' => 'User Management',
        'permissions' => [
            'view_users'         => ['View user list', ['admin']],
            'create_users'       => ['Create user', []],
            'edit_users'         => ['Edit user', []],
            'delete_users'       => ['Delete user', []],
            'manage_users'       => ['Manage users (legacy, all user actions)', ['admin']],
            'manage_roles'       => ['Manage roles', []],
            'manage_permissions' => ['Manage role permissions', []],
        ],
    ],

    'regions' => [
        'label' => 'Regions',
        'permissions' => [
            'view_regions'   => ['View regions', ['admin', 'region_officer', 'user']],
            'create_regions' => ['Add region', ['admin']],
            'edit_regions'   => ['Edit region', ['admin']],
            'delete_regions' => ['Delete region', ['admin']],
            'manage_regions' => ['Manage regions (legacy, all region actions)', ['admin']],
        ],
    ],

    'warehouses' => [
        'label' => 'Warehouses',
        'permissions' => [
            'view_warehouses'          => ['View warehouses', $staff],
            'view_warehouse_activity'  => ['View warehouse activity', $all],
            'manage_warehouses'        => ['Manage warehouses', ['admin']],
        ],
    ],

    'alert_management' => [
        'label' => 'Alert Management',
        'permissions' => [
            'view_alert_management'   => ['Open Alert Management', $all],
            'view_am_fire'            => ['View fire alerts', $all],
            'view_am_smoke'           => ['View smoke alerts', $all],
            'view_am_rodent'          => ['View rodent alerts', $all],
            'view_am_co2'             => ['View CO2 alerts', $all],
            'view_am_ph3'             => ['View PH3 alerts', $all],
            'export_alert_management' => ['Export alerts (CSV)', $all],
            'view_alert_snapshots'    => ['View snapshots / detection images', $all],
            'view_alert_bell'         => ['Header bell (new alert count)', $all],
            'remark_camera_alerts'    => ['WO remark on fire / smoke / rodent (closes alert)', ['warehouse_officer']],
            'close_camera_alerts'     => ['Close fire / smoke / rodent alert', ['warehouse_officer']],
            'act_sensor_alerts'       => ['Take action on CO2 / PH3 alert', ['warehouse_officer']],
            'close_sensor_alerts'     => ['Close CO2 / PH3 alert', ['warehouse_officer']],
            'ro_remark_alerts'        => ['RO remark (single)', ['region_officer']],
            'ro_bulk_remark_alerts'   => ['RO remark on multiple alerts at once', ['region_officer']],
        ],
    ],

    'alert_mail' => [
        'label' => 'Alert Mail',
        'permissions' => [
            'view_alert_mail'          => ['Open Alert Mail settings', []],
            'manage_alert_mail_smtp'   => ['Change sender / SMTP settings', []],
            'manage_alert_mail_schedule' => ['Change report schedule', []],
            'manage_alert_mail_instant'  => ['Change instant mail settings', []],
            'manage_alert_recipients'  => ['Add / edit / delete recipients', []],
            'send_alert_mail_now'      => ['Send report now / test mail', []],
            'view_alert_mail_logs'     => ['View mail logs', []],
            'view_alert_mail_schedule' => ['View Alert Mail Schedule page', ['admin']],
        ],
    ],

    'legacy_alerts' => [
        'label' => 'Alerts (AI / FNS / Gas pages)',
        'permissions' => [
            'view_fire_alerts'    => ['View fire alerts', $all],
            'view_smoke_alerts'   => ['View smoke alerts', $all],
            'view_rodent_alerts'  => ['View rodent alerts', $all],
            'view_fns_alerts'     => ['View FNS alerts', $all],
            'view_gas_alerts'     => ['View gas alerts', $all],
            'view_master_alerts'  => ['View all alerts (master list)', ['admin']],
            'export_alerts'       => ['Export alerts (Excel)', $all],
            'view_reports'        => ['View reports', $all],
        ],
    ],

    'iot' => [
        'label' => 'IoT / NMS',
        'permissions' => [
            'view_nms'             => ['View NMS', $all],
            'view_nms_map'         => ['View NMS map', ['admin']],
            'view_nms_api_monitor' => ['View API monitor', ['admin']],
            'view_iot_sensors'     => ['View CO2 / PH3 sensors', $all],
            'view_gate_wb'         => ['View gate / weighbridge activity', $all],
            'view_smart_lock'      => ['View smart lock activity', $all],
        ],
    ],

    'ai' => [
        'label' => 'AI Modules',
        'permissions' => [
            'view_frs'  => ['View FRS logs', $all],
            'view_sack' => ['View sack counting', $all],
        ],
    ],

    'cctv' => [
        'label' => 'CCTV',
        'permissions' => [
            'view_live_stream' => ['CCTV live streaming', $all],
            'view_cameras'     => ['View cameras by region / warehouse', $all],
            'manage_recording' => ['Manage recording', ['admin']],
        ],
    ],

    'sms' => [
        'label' => 'SMS',
        'permissions' => [
            'view_sms'  => ['Open SMS page', []],
            'send_sms'  => ['Send SMS', []],
            'clear_sms_history' => ['Clear SMS history', []],
        ],
    ],

    'profile' => [
        'label' => 'Profile',
        'permissions' => [
            'edit_profile'    => ['Edit own profile / password', $staff],
            'delete_profile'  => ['Delete own account', []],
        ],
    ],
];
