<?php

return [
    'dashboard' => [
        'path' => '/anslet/dashboard',
    ],

    // A matching email or role grants access. Leave both empty to deny access.
    'admins' => [
        'emails' => [],

        // A single Spatie Laravel Permission role on the host's auth guard.
        'role' => null,
    ],
];
