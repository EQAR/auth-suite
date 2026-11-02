<?php

/**
 * SAML 2.0 IdP configuration for SimpleSAMLphp.
 *
 * See: https://simplesamlphp.org/docs/stable/simplesamlphp-reference-idp-hosted
 */

include('getenv-docker.php');

$metadata[getenv_docker('SSP_BASE_URL')] = [
    /*
     * The hostname of the server (VHOST) that will use this SAML entity.
     *
     * Can be '__DEFAULT__', to use this entry by default.
     */
    'host' => '__DEFAULT__',

    /*
     * X.509 key and certificate. Relative to the cert directory.
     */
    'privatekey' => 'docker-saml.pem',
    'certificate' => 'docker-saml.crt',

    /*
     * Authentication source to use. Must be one that is configured in
     * 'config/authsources.php'.
     */
    'auth' => 'docker-ldap',

    /* unique ID for when needed */
    'userid.attribute' => 'uidNumber',

    /* Use the uri NameFormat on attributes. */
    'NameIDFormat' => 'urn:oasis:names:tc:SAML:2.0:nameid-format:persistent',
    'attributes.NameFormat' => 'urn:oasis:names:tc:SAML:2.0:attrname-format:uri',
    'authproc' => [
        // Default persistent NameID
        10 => [
            'class' => 'saml:PersistentNameID',
            'identifyingAttribute' => 'uid',
        ],
        // Convert LDAP names to oids.
        100 => [
            'class' => 'core:AttributeMap',
            'name2oid'
        ],
    ],

    'OrganizationName' => getenv_docker('SSP_ORG_NAME', '[OrganizationName]'),
    'OrganizationDisplayName' => getenv_docker('SSP_ORG_DISPLAY', '[OrganizationDisplayName'),
    'OrganizationURL' => getenv_docker('SSP_ORG_URL', '[OrganizationURL]'),

    'SingleSignOnServiceBinding' => [
        'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect',
        'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST',
    ],
    'SingleLogoutServiceBinding' => [
        'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect',
        'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST',
    ],

];

