<?php

return [
    'snmp_host' => env('XEROX_SNMP_HOST'),
    'snmp_community' => env('XEROX_SNMP_COMMUNITY'),
    // 'orders_enabled' => true,
    'to' => env('XEROX_ORDER_TO'),
    'cc' => env('XEROX_ORDER_CC'),
    'reply_to' => env('XEROX_ORDER_REPLY_TO', 'it@agencesocrate.com'),
    'equipment_serial' => env('XEROX_EQUIPMENT_SERIAL'),
];
