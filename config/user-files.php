<?php
return [
    // Production must explicitly select a persistent destination before uploads.
    'driver'=>env('USER_FILES_DRIVER','local'),
    'local_persistent'=>env('USER_FILES_LOCAL_PERSISTENT',false),
    'supabase_url'=>env('SUPABASE_STORAGE_URL'),
    'supabase_key'=>env('SUPABASE_STORAGE_SERVICE_KEY'),
    'bucket'=>env('SUPABASE_STORAGE_BUCKET','bovisoft-private'),
    // Ephemeral encrypted server cache, never a replacement for remote storage.
    'read_cache_seconds'=>60,
    'read_cache_max_bytes'=>1024*1024,
];
