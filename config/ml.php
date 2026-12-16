<?php

return [
    'base_url' => rtrim((string) env('ML_SERVICE_URL', 'http://127.0.0.1:8002'), '/'),
    'admin_token' => (string) env('ML_ADMIN_TOKEN', ''),
    'service_token' => (string) env('ML_SERVICE_TOKEN', ''),
    'connect_timeout' => (int) env('ML_CONNECT_TIMEOUT', 3),
    'timeout' => (int) env('ML_TIMEOUT', 10),
];
