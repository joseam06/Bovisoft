<?php
return [
    // Production must explicitly select a persistent destination before uploads.
    'driver'=>env('USER_FILES_DRIVER','local'),
    'local_persistent'=>env('USER_FILES_LOCAL_PERSISTENT',false),
    'supabase_url'=>env('SUPABASE_STORAGE_URL'),
    'supabase_key'=>env('SUPABASE_STORAGE_SERVICE_KEY'),
    'bucket'=>env('SUPABASE_STORAGE_BUCKET','bovisoft-private'),
];
