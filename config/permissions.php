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
            'view_my_dashboard'      => ['My Dashboard (modules as per permissions)', []],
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
            'view_am_frs'             => ['View FRS (unknown face) alerts', $all],
            'view_am_co2'             => ['View CO2 alerts', $all],
            'view_am_ph3'             => ['View PH3 alerts', $all],
            'view_am_nvr'             => ['View NVR alerts', $all],
            'view_am_bts'             => ['View BTS alerts', $all],
            'view_am_workstation'     => ['View Workstation alerts', $all],
            'view_am_co2_sensor'      => ['View CO2 sensor device alerts', $all],
            'view_am_ph3_sensor'      => ['View PH3 sensor device alerts', $all],
            'export_alert_management' => ['Export alerts (CSV)', $all],
            'view_alert_snapshots'    => ['View snapshots / detection images', $all],
            'view_alert_bell'         => ['Header bell (new alert count)', $all],
            // Remark actions: not tied to any role, give them on the Roles & Permissions page.
            // The role only decides the style: Region Officer adds an RO remark, others the WO remark / action.
            'remark_camera_alerts'      => ['Remark on camera alert', []],
            'auto_close_camera_alerts'  => ['With remark auto close (camera alert)', []],
            'bulk_remark_camera_alerts' => ['Remark multiple alerts at once (camera alert)', []],
            'act_sensor_alerts'         => ['Remark on CO2 / PH3', []],
            'auto_close_sensor_alerts'  => ['Auto close after remark on CO2 / PH3', []],
            'bulk_remark_sensor_alerts' => ['Remark multiple CO2 / PH3 alerts at once (RO remark)', []],
            'remark_device_alerts'      => ['Remark on NVR / BTS / Workstation / sensor device alert', []],
            'auto_close_device_alerts'  => ['With remark auto close (NVR / BTS / Workstation / sensor device)', []],
            'bulk_remark_device_alerts' => ['Remark multiple alerts at once (NVR / BTS / Workstation / sensor device)', []],
        ],
    ],

    // Communication: same order as the sidebar (Mail, SMS, Schedule).
    'alert_mail' => [
        'label' => 'Communication · Mail',
        'permissions' => [
            'view_alert_mail'          => ['Open Mail page (Test, Recipients, Sender, What will go, Logs)', []],
            'send_alert_mail_now'      => ['Mail → Test: send a test mail / report now', []],
            'manage_alert_recipients'  => ['Mail → Add / edit / delete recipients, and set what they get on Schedule', []],
            'manage_alert_mail_smtp'   => ['Mail → Sender: change SMTP settings / sending on-off', []],
            'view_alert_mail_logs'     => ['Mail → Logs', []],
            'manage_alert_mail_schedule' => ['Mail → change default report times', []],
            'manage_alert_mail_instant'  => ['Mail → instant mail on / off per type', []],
        ],
    ],

    'sms' => [
        'label' => 'Communication · SMS',
        'permissions' => [
            'view_sms'  => ['Open SMS page (Test, Recipients, Sender, What will go, Logs)', []],
            'send_sms'  => ['SMS → Test, add / edit recipients, send hours, and set what they get on Schedule', []],
            'clear_sms_history' => ['SMS → clear logs', []],
        ],
    ],

    'schedule' => [
        'label' => 'Communication · Schedule',
        'permissions' => [
            'view_alert_mail_schedule' => ['Open Schedule page and "What actually goes" page', ['admin']],
            'manage_schedule_plan'     => ['Edit the planned schedule (add / edit / delete rows)', []],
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
];
