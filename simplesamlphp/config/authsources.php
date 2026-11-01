<?php

include('getenv-docker.php');

$config = [

    // This is a authentication source which handles admin authentication.
    'admin' => [
        // The default is to use core:AdminPassword, but it can be replaced with
        // any authentication source.
        'core:AdminPassword',
    ],

    // This auth source will authenticate against the local IdP
    'docker-sp' => [
        'saml:SP',

        // The entity ID of this SP.
        'entityID' => getenv_docker('SSP_BASE_URL'),

        // The entity ID of the IdP this should SP should contact.
        // Can be NULL/unset, in which case the user will be shown a list of available IdPs.
        'idp' => getenv_docker('SSP_BASE_URL'),

        // The URL to the discovery service.
        // Can be NULL/unset, in which case a builtin discovery service will be used.
        'discoURL' => null,

        /*
         * The attributes parameter must contain an array of desired attributes by the SP.
         * The attributes can be expressed as an array of names or as an associative array
         * in the form of 'friendlyName' => 'name'. This feature requires 'name' to be set.
         * The metadata will then be created as follows:
         * <md:RequestedAttribute FriendlyName="friendlyName" Name="name" />
         */
        /*'name' => array(
             'en' => 'A service',
             'no' => 'En tjeneste',
          ),

          'attributes' => array(
            'attrname' => 'urn:oid:x.x.x.x',
        ),*/
        /*'attributes.required' => array (
            'urn:oid:x.x.x.x',
        ),*/
    ],

    // Local LDAP server
    'docker-ldap' => [
        'ldap:Ldap',

        // Give the user an option to save their username for future login attempts
        // And when enabled, what should the default be, to save the username or not
        //'remember.username.enabled' => FALSE,
        //'remember.username.checked' => FALSE,

        // The connection string for the LDAP-server.
        'connection_string' => 'ldap://slapd',

        // Whether SSL/TLS should be used when contacting the LDAP server.
        // (none since communication is to another container only)
        'encryption' => 'none',

        // The LDAP version to use when interfacing the LDAP-server.
        'version' => 3,

        // Set to TRUE to enable LDAP debug level. Passed to the LDAP connector class.
        //
        // Default: FALSE
        // Required: No
        'ldap.debug' => false,

        // The LDAP-options to pass when setting up a connection
        // See [Symfony documentation][1]
        'options' => [
            // Set whether to follow referrals.
            // AD Controllers may require 0x00 to function.
            // Possible values are 0x00 (NEVER), 0x01 (SEARCHING),
            //   0x02 (FINDING) or 0x03 (ALWAYS).
            'referrals' => 0x00,
            'network_timeout' => 5,
        ],

        // The connector to use.
        // Defaults to '\SimpleSAML\Module\ldap\Connector\Ldap', but can be set
        // to '\SimpleSAML\Module\ldap\Connector\ActiveDirectory' when
        // authenticating against Microsoft Active Directory. This will
        // provide you with more specific error messages.
        'connector' => '\SimpleSAML\Module\ldap\Connector\Ldap',

        // Which attributes should be retrieved from the LDAP server.
        // This can be an array of attribute names, or NULL, in which case
        // all attributes are fetched.
        'attributes' => NULL,

         // Which attributes should be base64 encoded after retrieval from
         // the LDAP server.
        'attributes.binary' => [
            'jpegPhoto',
            'objectGUID',
            'objectSid',
            'mS-DS-ConsistencyGuid'
        ],

        // Use search rather than a DN pattern
        'search.enable' => true,
        'dnpattern' => NULL,

        // The DN which will be used as a base for the search.
        'search.base' => [
            getenv_docker('LDAP_SUFFIX'),
        ],

        // The scope of the search: subtree
        'search.scope' => 'sub',

        // The attributes the username should match against.
        'search.attributes' => [
            'uid',
            'mail'
        ],

        // Additional LDAP filters appended to the search attributes
        'search.filter' => '(|(objectclass=posixAccount)(objectclass=inetOrgPerson))',

        // The username & password the SimpleSAMLphp should bind to before searching. If
        // (null: no bind will be performed before searching)
        'search.username' => null,
        'search.password' => null,

        'core:loginpage_links' => [
            [
                'href' => getenv_docker('LDAPCHERRY_URL') . '/reset_password',
                'text' => 'Reset my password',
            ],
        ],

    ],

];

