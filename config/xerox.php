<?php

return [
    'to' => env('XEROX_ORDER_TO'),
    'cc' => env('XEROX_ORDER_CC'),
    'reply_to' => env('XEROX_ORDER_REPLY_TO', 'it@agencesocrate.com'),
    'equipment_serial' => env('XEROX_EQUIPMENT_SERIAL'),
];
