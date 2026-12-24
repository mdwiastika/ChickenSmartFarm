<?php

return [
    'enabled' => (bool) env('IOT_ENABLED', false),
    'timezone' => env('IOT_TIMEZONE', 'Asia/Jakarta'),
    'mqtt_host' => env('MQTT_HOST', 'localhost'),
    'mqtt_port' => (int) env('MQTT_PORT', 8883),
    'mqtt_ca' => env('MQTT_CA'),
    'mqtt_client_id' => env('MQTT_SUBSCRIBER_ID', 'smart-farming-laravel'),
    'mqtt_client_config' => env('MQTT_CLIENT_CONFIG'),
    'mqtt_persistent' => (bool) env('MQTT_PERSISTENT_PUBLISHER', true),
    'max_feed_grams' => 10000,
    'sensor_max_age' => 60,
    'command_timeout' => 90,
    'firmware_release' => (int) env('IOT_OTA_RELEASE', 0),
];
