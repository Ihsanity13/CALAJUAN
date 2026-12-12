<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    /*
    | Where uploads go. Locally: "public" (photos, avatars) and "local" (owner
    | permits, private) on this computer. In production (.env.production):
    | "supabase_photos" and "supabase_documents", two Supabase Storage buckets.
    */
    'media_disk' => env('MEDIA_DISK', 'public'),

    'documents_disk' => env('DOCUMENTS_DISK', 'local'),

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

        // SUPABASE STORAGE through its S3-compatible endpoint. Keys come from
        // Supabase > Project Settings > Storage > S3 access keys.
        // "calajuan-photos" is a public bucket (anyone can view a place photo);
        // "calajuan-documents" is private (permits: only the app can read them).
        'supabase_photos' => [
            'driver' => 's3',
            'key' => env('SUPABASE_S3_KEY'),
            'secret' => env('SUPABASE_S3_SECRET'),
            'region' => env('SUPABASE_S3_REGION', 'ap-southeast-1'),
            'bucket' => env('SUPABASE_PHOTOS_BUCKET', 'calajuan-photos'),
            'endpoint' => env('SUPABASE_URL') ? rtrim(env('SUPABASE_URL'), '/').'/storage/v1/s3' : null,
            'url' => env('SUPABASE_URL') ? rtrim(env('SUPABASE_URL'), '/').'/storage/v1/object/public/'.env('SUPABASE_PHOTOS_BUCKET', 'calajuan-photos') : null,
            'use_path_style_endpoint' => true,
            'visibility' => 'public',
            'throw' => false,
            'report' => true,   // the cause goes to the log; App\Support\Media tells the visitor
        ],

        'supabase_documents' => [
            'driver' => 's3',
            'key' => env('SUPABASE_S3_KEY'),
            'secret' => env('SUPABASE_S3_SECRET'),
            'region' => env('SUPABASE_S3_REGION', 'ap-southeast-1'),
            'bucket' => env('SUPABASE_DOCUMENTS_BUCKET', 'calajuan-documents'),
            'endpoint' => env('SUPABASE_URL') ? rtrim(env('SUPABASE_URL'), '/').'/storage/v1/s3' : null,
            'use_path_style_endpoint' => true,
            'throw' => false,
            'report' => true,   // the cause goes to the log; App\Support\Media tells the visitor
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
