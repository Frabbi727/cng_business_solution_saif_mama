<?php

return [

    /*
    | The first owner account, created by `php artisan db:seed` when there is no owner yet.
    | Set the values in .env. Never write a real password here.
    */
    'owner' => [
        'name' => env('OWNER_NAME', 'Owner'),
        'phone' => env('OWNER_PHONE'),
        'password' => env('OWNER_PASSWORD'),
    ],

    /*
    | Where the backup files are, and where pg_dump and psql are when they are not on the PATH.
    | The nightly job on the computer must write into the same folder.
    */
    'backup' => [
        'folder' => env('BACKUP_FOLDER') ?: storage_path('app/backups'),
        'programs' => env('BACKUP_PROGRAMS', ''),
        // An empty database to check a backup in, for a server where the app may not make one. Everything in it is erased.
        'check' => ['database' => env('BACKUP_CHECK_DATABASE'), 'username' => env('BACKUP_CHECK_USERNAME'), 'password' => env('BACKUP_CHECK_PASSWORD')],
    ],

];
