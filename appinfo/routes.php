<?php
return [
    'ocs' => [
        // Toggle OpenRoom mode on a room (moderator only)
        ['name' => 'Room#toggle',   'url' => '/api/v1/room/{token}/persistent', 'verb' => 'POST'],
        // Get OpenRoom status + participant list
        ['name' => 'Room#status',   'url' => '/api/v1/room/{token}/status',     'verb' => 'GET'],
    ],
    'routes' => [
        // Admin settings page
        ['name' => 'Admin#index',   'url' => '/admin',  'verb' => 'GET'],
        ['name' => 'Admin#save',    'url' => '/admin',  'verb' => 'POST'],
    ],
];