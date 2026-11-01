<?php

include('getenv-docker.php');

$metadata[getenv_docker('SSP_BASE_URL')] = [
    'name'                  => getenv_docker('SSP_ORG_DISPLAY', 'Local IdP'),
    'certificate'           => 'docker-saml.crt',
    'SingleSignOnService'   => [
        [
            'Location' => getenv_docker('SSP_BASE_URL') . '/saml2/idp/SSOService.php',
        ],
    ],
    'SingleLogoutService'   => [
        [
            'Location' => getenv_docker('SSP_BASE_URL') . '/saml2/idp/SingleLogoutService.php',
        ],
    ],
];

