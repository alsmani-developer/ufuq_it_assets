<?php

function asset_categories(): array
{
    return [
        'cctv' => [
            'label' => 'cat_cctv',
            'fields' => ['type_model', 'quantity', 'notes'],
        ],
        'switch' => [
            'label' => 'cat_switch',
            'fields' => ['type_model', 'quantity', 'ports', 'notes'],
        ],
        'router_ap' => [
            'label' => 'cat_router_ap',
            'fields' => ['type_model', 'quantity', 'notes'],
        ],
        'internet' => [
            'label' => 'cat_internet',
            'fields' => ['type_model', 'gateway_ip', 'gateway_user', 'gateway_password', 'notes'],
        ],
        'mobile' => [
            'label' => 'cat_mobile',
            'fields' => ['type_model', 'quantity', 'notes'],
        ],
        'laptop' => [
            'label' => 'cat_laptop',
            'fields' => ['type_model', 'quantity', 'notes'],
        ],
        'computer' => [
            'label' => 'cat_computer',
            'fields' => ['type_model', 'quantity', 'appendix', 'notes'],
        ],
        'screen' => [
            'label' => 'cat_screen',
            'fields' => ['type_model', 'quantity', 'notes'],
        ],
        'printer' => [
            'label' => 'cat_printer',
            'fields' => ['type_model', 'quantity', 'notes'],
        ],
        'tablet' => [
            'label' => 'cat_tablet',
            'fields' => ['type_model', 'quantity', 'notes'],
        ],
        'pos' => [
            'label' => 'cat_pos',
            'fields' => ['type_model', 'quantity', 'notes'],
        ],
        'server' => [
            'label' => 'cat_server',
            'fields' => ['type_model', 'quantity', 'notes'],
        ],
        'ups' => [
            'label' => 'cat_ups',
            'fields' => ['type_model', 'quantity', 'notes'],
        ],
        'dvr_nvr' => [
            'label' => 'cat_dvr_nvr',
            'fields' => ['type_model', 'quantity', 'notes'],
        ],
        'ip_phone' => [
            'label' => 'cat_ip_phone',
            'fields' => ['type_model', 'quantity', 'notes'],
        ],
        'other' => [
            'label' => 'cat_other',
            'fields' => ['type_model', 'quantity', 'notes'],
        ],
    ];
}

function appendix_options(): array
{
    return [
        'keyboard' => 'appendix_keyboard',
        'mouse' => 'appendix_mouse',
        'ups' => 'appendix_ups',
        'speakers' => 'appendix_speakers',
        'webcam' => 'appendix_webcam',
    ];
}

function location_types(): array
{
    return [
        'branch' => 'type_branch',
        'department' => 'type_department',
        'office' => 'type_office',
        'warehouse' => 'type_warehouse',
        'hq' => 'type_hq',
        'other' => 'type_other',
    ];
}

function location_type_enum_sql(): string
{
    return "'branch','department','office','warehouse','hq','other'";
}

function locations_url(string $type = 'branch', string $action = 'list', int $id = 0): string
{
    $query = ['type' => $type];
    if ($action !== 'list') {
        $query['action'] = $action;
    }
    if ($id > 0) {
        $query['id'] = $id;
    }
    return 'locations.php?' . http_build_query($query);
}
