Authentication services suite
=============================

Work in progress. Includes:

- MIT Kerberos 5
- LDAP
- LdapCherry
- SimpleSAMLphp

Users have a Kerberos principal and an LDAP entry whose `userPassword` is
`{SASL}<uid>@<REALM>`, so LDAP, LdapCherry and SAML logins all check the
Kerberos password.


Deployment
----------

Everything is configured through `.env` in the repository root, and local
additions go in `docker-compose.override.yaml`. Both files are git-ignored.

### Profiles

Set the role of the server with `COMPOSE_PROFILES` in `.env`:

| Profile   | Services                                                   |
|-----------|------------------------------------------------------------|
| `solo`    | kadmin, kdc, slapd, ldapcherry, simplesamlphp, web         |
| `main`    | as `solo`, plus kprop (pushes the KDC database to replicas) |
| `replica` | kdc, kpropd, slapd (read-only copies of a `main` server)   |

### Configuration (`.env`)

```sh
COMPOSE_PROFILES=solo
REALM_NAME="Example Org"

# Kerberos
KRB_REALM=EXAMPLE.ORG
KRB_MASTER_PASSWORD=...       # random if empty (printed in kadmin log)
KRB_ADMIN_PASSWORD=...        # for admin and admin/admin; random if empty

# LDAP: the suffix must start with o= or ou= for a new database
LDAP_SUFFIX="ou=users,dc=example,dc=org"
LDAP_HOSTNAME="ldap.example.org"   # FQDN that clients use for GSSAPI

# LdapCherry
LDAPCHERRY_URL="https://accounts.example.org"   # also linked from the SSO login page
LDAPCHERRY_MAILFROM="Accounts <no-reply@example.org>"
#LDAPCHERRY_PARENT_DN="[ 'ou=users,dc=example,dc=org' ]"   # default: LDAP_SUFFIX
#LDAPCHERRY_ADMIN_GROUP_DN="cn=admin,ou=users,dc=example,dc=org"

# SimpleSAMLphp
SSP_BASE_URL="https://sso.example.org"    # also the IdP entity ID
SSP_SECRET_SALT=...
SSP_ADMIN_PASSWORD=...
SSP_ORG_DISPLAY="Example Org"
#SSP_THEME="localtheme:eqartheme"
#SSP_SAML_CERT_SUBJECT="/C=BE/O=Example Org/CN=Example Org"   # for a new signing cert; default built from REALM_NAME

# Mail relay
SMTP_HOST="smtp.example.org"
SMTP_PORT="587"
SMTP_FROM="no-reply@example.org"

# Published ports (defaults shown)
#LDAP_PORT=389
#LDAPCHERRY_PORT=8389
#WEB_PORT=8080
```

The KDC (88) and kadmin (749) ports are not published by default. To reach
them from outside, publish them in `docker-compose.override.yaml`:

```yaml
services:
  kdc:
    ports:
      - "88:88/tcp"
      - "88:88/udp"
  kadmin:
    ports:
      - "749:749/tcp"
```

`docker-compose.yaml` bind-mounts these paths from `config/`:

| Path                               | Service       | Contents                                     |
|------------------------------------|---------------|----------------------------------------------|
| `config/user_profile.mobileconfig` | ldapcherry    | template for the Apple configuration profile |
| `config/saml20-sp-remote.d/`       | simplesamlphp | one metadata file per service provider       |
| `config/ldap/schema.d/`            | slapd         | extra schemas (see case 2)                   |
| `config/ldap/olc.d/`               | slapd         | `cn=config` modifications (see case 2)       |

Create `config/user_profile.mobileconfig` before the first start. If it is
missing, Docker creates a directory in its place. Missing directories are
created empty.

### Case 1: new server and realm

1. Create `.env` as above (`COMPOSE_PROFILES=solo`, or `main` if replicas
   will follow).
2. Build and start:

   ```sh
   docker compose up -d --build
   docker compose logs -f kadmin
   ```

   On first start:
   - **kadmin** creates the Kerberos database, the principals `admin` and
     `admin/admin`, and keytabs for slapd, LdapCherry and kprop.
   - **slapd** creates the LDAP suffix, the user `uid=admin`, the group
     `cn=admin` (LDAP administrators) and `cn=syncrepl`.
3. Log in to LdapCherry (`LDAPCHERRY_URL`, port 8389) as `admin` with
   `KRB_ADMIN_PASSWORD`, and create users.
4. Register each service provider in its own file in
   `config/saml20-sp-remote.d/`, for example `config/saml20-sp-remote.d/wiki.php`:

   ```php
   <?php
   $metadata['https://wiki.example.org/saml/metadata'] = [
       'AssertionConsumerService' => [
           ['Location' => 'https://wiki.example.org/saml/acs'],
       ],
       'name' => 'Wiki',
   ];
   ```

   Files are loaded in name order. The directory is bind-mounted, so new or
   changed files need no image rebuild.

   Service providers get the IdP metadata at
   `${SSP_BASE_URL}/module.php/saml/idp/metadata`. The signing certificate is
   created on first start and kept in the `samlcert` volume. It is generated,
   or imported from an old installation (see case 2).

### Case 2: migrating an existing installation

Put the exported data and the SAML signing key into `initdb.d/`. Put extra
LDAP schemas into `config/ldap/schema.d/` and LDAP config changes into
`config/ldap/olc.d/`. Before the first start, mount `initdb.d/` in
`docker-compose.override.yaml`:

```yaml
services:
  kadmin:
    volumes:
      - ./initdb.d:/initdb.d:ro
  slapd:
    volumes:
      - ./initdb.d:/initdb.d:ro
  simplesamlphp:
    volumes:
      - ./initdb.d:/initdb.d:ro
```

Data is only imported into empty volumes. To re-run an import, remove the
volume first, for example `docker volume rm auth-suite_ldap` (Compose prefixes
volume names with the project name).

**Kerberos.** On the old KDC, dump the database and copy the stash file:

```sh
kdb5_util dump krb5_dump          # -> initdb.d/krb5_dump
cp /etc/krb5kdc/stash krb5_stash  # -> initdb.d/krb5_stash (path varies by distribution)
```

- `KRB_REALM` must match the realm in the dump.
- The existing admin passwords stay valid. `KRB_MASTER_PASSWORD` and
  `KRB_ADMIN_PASSWORD` are not used.
- kadmin writes new keytabs for its service principals:
  - `ldap/<LDAP_HOSTNAME>`
  - `host/<LDAP_HOSTNAME>`
  - `ldapcherry/ldapcherry`
  - `host/kprop`

  If one of these already exists in the dump, its key is re-randomised. Old
  keytabs for that principal stop working.
- New keys use AES only. Principals that only have legacy keys (DES or RC4)
  need a password change.

**LDAP.** Export the directory on the old server and place it in `initdb.d/`:

```sh
slapcat -b "ou=users,dc=example,dc=org" -l users.ldif   # -> initdb.d/users.ldif
```

- **Suffix.** `LDAP_SUFFIX` must equal the exported suffix. The LDIF must
  include the suffix entry itself.
- **Admin group.** Write access is granted to members of the groupOfNames
  `cn=admin,<LDAP_SUFFIX>`. Add that group to the LDIF if the old directory
  doesn't have it.
- **Passwords.** For a user to log in with their Kerberos password, set their
  `userPassword` to `{SASL}<uid>@<REALM>`. LdapCherry sets this for users it
  creates. Users who keep an existing password hash still log in with that
  password.
- **Extra schemas.** The image already includes the core, cosine, nis,
  inetorgperson, mozilla, samba, apple and guacamole schemas. Put any other
  schema into `config/ldap/schema.d/` as `cn=config` LDIF
  (`dn: cn=<name>,cn=schema,cn=config`, file extension `.ldif`).
- **Config changes.** Put changes to `cn=config` (ACLs, indexes) into
  `config/ldap/olc.d/` as LDIF with `changetype: modify`.
- **Keep the files.** The slapd configuration is rebuilt from these two
  directories on every container start, so leave the files in place.

**SimpleSAMLphp.** The IdP entity ID is `SSP_BASE_URL`. To keep existing
service providers working without changing their configuration:

- **Signing key.** Put the old certificate and private key (PEM, key without
  passphrase) into `initdb.d/`:
  - `initdb.d/saml-cert.crt`
  - `initdb.d/saml-key.pem`

  They are imported on first start, while the `samlcert` volume is empty. If
  either file is missing, a new certificate is generated instead. To import
  into a running installation, recreate the volume:

  ```sh
  docker compose rm -sf simplesamlphp
  docker volume rm auth-suite_samlcert
  docker compose up -d simplesamlphp
  ```
- **Service provider list.** Copy each SP's entry from the old
  `saml20-sp-remote.php` into its own file in `config/saml20-sp-remote.d/`, as
  in case 1.
- **Secret salt.** Keep the old `SSP_SECRET_SALT` if service providers rely on
  persistent or targeted IDs.

### Adding a replica

1. **Main server.** Set `COMPOSE_PROFILES=main` and list the replicas' FQDNs in
   `KPROP_REPLICAS` and `LDAP_REPLICAS`, then restart.
2. **Collect files.** kadmin writes one keytab directory per replica into the
   `keytab` volume. Copy the files for the replica, together with the stash:

   ```sh
   docker compose cp kadmin:/var/lib/krb5kdc/stash replica_initdb.d/krb5_stash
   docker compose cp kadmin:/etc/krb5keytab/<kprop-replica>/kpropd.keytab replica_initdb.d/
   docker compose cp kadmin:/etc/krb5keytab/<ldap-replica>/slapd.keytab replica_initdb.d/
   ```

3. **Replica.** Use `COMPOSE_PROFILES=replica`, set the same `KRB_REALM` and
   `LDAP_SUFFIX`, and set:
   - `LDAP_HOSTNAME` and `KPROPD_HOSTNAME` to the replica's own FQDNs
   - `LDAP_SYNCREPL_PROVIDER` to the main LDAP server

   Mount `replica_initdb.d` as `/initdb.d` for kpropd and slapd, as
   `docker-compose.replica.yaml` does.

The replica's KDC starts once the first propagation has arrived (`KPROP_CRON`,
default every 10 minutes).
