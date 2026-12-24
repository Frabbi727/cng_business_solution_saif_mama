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

];
