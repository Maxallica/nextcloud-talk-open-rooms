<?php
return [
    'ocs' => [
        ['name' => 'Room#toggle', 'url' => '/api/v1/room/{token}/persistent', 'verb' => 'POST'],
        ['name' => 'Room#status', 'url' => '/api/v1/room/{token}/status',     'verb' => 'GET'],
    ],
    'routes' => [
        ['name' => 'Admin#index', 'url' => '/admin', 'verb' => 'GET'],
        ['name' => 'Admin#save',  'url' => '/admin', 'verb' => 'POST'],
    ],
];
