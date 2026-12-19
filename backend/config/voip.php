<?php

return [
    // سایت‌هایی که بدون مرکز تلفن واقعی، مکالمهٔ نمونه نشان می‌دهند.
    'demo_tenants' => array_values(array_filter(array_map('trim', explode(',', (string) env('VOIP_DEMO_TENANTS', 'demo'))))),
];
