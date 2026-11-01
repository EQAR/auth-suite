<?php

include('getenv-docker.php');

/* local SP : used for testing */
$metadata[getenv_docker('SSP_BASE_URL')] = [
    'AssertionConsumerService' => [
        [
            'Location' => getenv_docker('SSP_BASE_URL').'/module.php/saml/sp/saml2-acs.php/docker-sp',
        ],
    ],
    'SingleLogoutService' => [
        [
            'Location' => getenv_docker('SSP_BASE_URL').'/module.php/saml/sp/saml2-logout.php/docker-sp',
        ],
    ],

    'name' =>   'Local SP',

];

$files = glob(__DIR__ . '/saml20-sp-remote.d/*.php');

if ($files !== false) {
    sort($files); // load in a predictable order
    foreach ($files as $file) {
        include $file;
    }
}

