<?php

return [
    'hr-tools' => [
        'name' => 'HR Tools',
        'icon' => 'fas fa-users',
        'route_segment' => 'hr',
        'permission' => array_map(fn ($key) => "global.$key", array_diff(array_keys(require __DIR__.'/permissions.php'), ['hr_linked_characters'])),
        'entries' => [
            ['name' => 'Diplomacy', 'icon' => 'fas fa-handshake', 'route' => 'hr.diplomacy',
                'permission' => 'global.hr_diplomacy'],
            ['name' => 'Blacklist', 'icon' => 'fas fa-ban', 'route' => 'hr.blacklist',
                'permission' => ['global.hr_blacklist_view', 'global.hr_blacklist_add', 'global.hr_blacklist_remove']],
            ['name' => 'Recruitment', 'icon' => 'fas fa-user-plus', 'route' => 'hr.recruitment',
                'permission' => ['global.hr_recruitment', 'global.hr_opsec']],
        ],
    ],
];
