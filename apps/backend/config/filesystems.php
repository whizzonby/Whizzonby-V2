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

        // Website images uploaded through the admin media library. NOT web-accessible:
        // files are served by MediaController, and only while the asset is public.
        'website_media' => [
            'driver' => 'local',
            'root' => storage_path('app/website-media'),
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],

        // Sprint 3: private project evidence (repository exports, confirmations, client approvals).
        // Never served by any public route; downloaded only through an authorised admin action.
        // Production: a separate private S3 bucket/prefix with no public access.
        'evidence' => [
            'driver' => 'local',
            'root' => storage_path('app/evidence'),
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],

        // Sprint 4: procurement documents and generated capability statements. Private: files are
        // served only by ProcurementFileController after a visibility, publication or access-grant
        // check. Production: a private S3 bucket/prefix with public access blocked.
        'procurement_documents' => [
            'driver' => 'local',
            'root' => storage_path('app/procurement-documents'),
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],

        // Sprint 4: supplier evidence (registration confirmations, certificates, insurance
        // schedules). Never served publicly; downloaded only by authorised administrators.
        'procurement_evidence' => [
            'driver' => 'local',
            'root' => storage_path('app/procurement-evidence'),
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],
        // Sprint 5: commercial documents (proposals, quotations, contracts, NDAs, correspondence).
        // Private; served only by AdminCommercialFileController after a permission check.
        // Never used by any public route. Production: a private S3 prefix with public access blocked.
        'commercial_documents' => [
            'driver' => 'local',
            'root' => storage_path('app/commercial-documents'),
            'visibility' => 'private',
            'throw' => true,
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
            // Objects are private. Access goes through short-lived signed URLs after an authorisation check.
            'visibility' => 'private',
            'throw' => false,
            'report' => false,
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
