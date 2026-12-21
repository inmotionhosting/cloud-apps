<?php return [
    'central_launch' => null,
    'brand' => [
        'code' => 'imh',
        'name' => 'BoldGrid',
        'title' => 'Cloud WordPress Apps | BoldGrid',
        'tagline' => 'Cloud Wordpress Premium',
        'stylesheet' => './assets/css/style.css',
        'url' => 'https://www.boldgrid.com/central/cloud-wordpress',
        'favicon' => 'assets/img/favicon.ico',
        'authPath' => 'auth.php',
        'authRedirect' => 'files.php',
        'authDeny' => 'https://cloudwp.dev',
        'apiServer' => 'https://api.boldgrid.com/',
        'images' => [
            'navLogo' => [
                'src' => './assets/img/header-logo.png',
            ]
        ]
    ],
    'adminer' => [
        'path' => 'database.php?bg_connect=1',
        'menuName' => 'Database',
        'showVersion' => true,
    ],
    'tinyfilemanager' => [
        'path' => 'files.php',
        'menuName' => 'Files',
        'excludedItems' => ['.bgdata', '.bgwpdb.conf.php'],
    ],
    'cookiePath' => '/' . strtok( $_SERVER['REQUEST_URI'], '/' ) . '/apps',
];
