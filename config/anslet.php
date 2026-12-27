<?php

return [
    'dashboard' => [
        'path' => '/anslet/dashboard',
    ],

    'knowledge_base' => [
        // Relative to the host repository. Use '/blah' to read that folder directly.
        'path' => '/docs/knowledgebase/{slug}',

        // Optional paths keyed by section slug, e.g. ['billing' => '/help/invoices'].
        'section_paths' => [],

        'scout' => [
            // Set null to follow the driver in the host's config/scout.php.
            'driver' => env('ANSLET_SCOUT_DRIVER', env('SCOUT_DRIVER', 'database')),

            // Article settings for Scout's sync-index-settings command. The host can
            // override these in config/scout.php. Scout reads its own credentials.
            'index_settings' => [
                'algolia' => [
                    'searchableAttributes' => ['title', 'path', 'body'],
                    'attributesForFaceting' => ['filterOnly(section_id)'],
                ],
                'meilisearch' => [
                    'searchableAttributes' => ['title', 'path', 'body'],
                    'filterableAttributes' => ['section_id'],
                ],
            ],
        ],
    ],

    // A matching email or role grants access. Leave both empty to deny access.
    'admins' => [
        'emails' => [],

        // A single Spatie Laravel Permission role on the host's auth guard.
        'role' => null,
    ],
];
