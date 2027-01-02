<?php

use App\Services\Access\Ludoistic;

return [

    /*
    |--------------------------------------------------------------------------
    | Managed Services
    |--------------------------------------------------------------------------
    |
    | Services where admins can see and set what each person can do. Each one
    | implements App\Services\Access\ManagedService, and only appears once it
    | says it is configured.
    |
    */

    'services' => [
        Ludoistic::class,
    ],

];
