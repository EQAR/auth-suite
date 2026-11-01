# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

A Docker Compose suite of authentication services: MIT Kerberos 5 (kadmin, kdc, kprop/kpropd), OpenLDAP (slapd + saslauthd), LdapCherry (self-service user management, built from the `EQAR/ldapcherry` fork on GitHub) and a SimpleSAMLphp IdP (php-fpm + nginx). There is no application code, test suite or linter: the work is in the Dockerfiles, the shell entrypoints and the config templates.

## Commands

The active role comes from `COMPOSE_PROFILES` in `.env`, not from `--profile` flags:
- `solo`: one KDC + LDAP, no replication
- `main`: primary, adds `kprop`, which pushes the KDC database to replicas on a cron schedule
- `replica`: kdc + kpropd + slapd as a syncrepl consumer

```sh
docker compose build                    # build all images for the active profile
docker compose up -d --build slapd      # rebuild/restart one service
docker compose logs -f slapd kadmin
docker compose exec kadmin kadmin.local listprincs
```

Replica stack (local replication test). The main stack must be up first, because its `docker-compose.override.yaml` creates the shared `prop-test-local` network:

```sh
docker compose --env-file .env_replica -f docker-compose.yaml -f docker-compose.replica.yaml up -d
```

`docker compose down -v` deletes the named volumes (`kdb`, `ldap`, `keytab`, `samlcert`). That wipes the Kerberos DB, the LDAP data, all keytabs and the SAML signing cert.

`krb5test.conf` is a client config for testing from the host (`KRB5_CONFIG=./krb5test.conf kinit ...`). `docker-compose.yaml` does not publish the KDC or kadmin ports. The local override publishes them on 9088/9749, and `krb5test.conf` points there.

## Architecture

### Config generation
Every image in `build/` copies `build/etc/**` to `/usr/local/share/etc-templates/`. At start, `generate_config` in `build/entrypoint.common.sh` renders those templates with `envsubst` into `/etc/`.
- envsubst has no default values, so defaults are set in `entrypoint.common.sh` (`KRB_MAX_LIFE`, `KPROP_CRON`, `LDAP_SYNCREPL_PROVIDER_PORT`, `MY_FQDN`, …). Put new defaults there.
- `entrypoint.ldapcherry.sh` passes an explicit list of variables to `generate_config`. A new `${VAR}` in an ldapcherry template must also be added to that list, or it stays unrendered.
- `generate_config` also adds a `[domain_realm]` section to krb5.conf that maps every configured hostname (`LDAP_HOSTNAME`, `*_REPLICAS`, `KPROPD_HOSTNAME`, …) to the realm.
- Template changes only take effect after an image rebuild.

### Startup ordering and keytabs (shared `keytab` volume)
- **kadmin** owns initialisation. It creates the KDB (from `/initdb.d/krb5_stash` + `krb5_dump` if present, otherwise new, with random passwords printed to the log if none are set). It then calls `check_principal_keytab` for every service principal and writes keytabs into `/etc/krb5keytab`:
  - `slapd.keytab`, `ldapcherry.keytab`, `kprop.keytab`
  - one `<replica-host>/` subdirectory per entry in `KPROP_REPLICAS` / `LDAP_REPLICAS`
- **kdc** blocks until `/var/lib/krb5kdc/principal` exists. On main that file comes from kadmin; on a replica it comes from kpropd.
- **slapd** waits for `kdc:88`; **ldapcherry** waits for `slapd:389`.
- **Replicas** have no kadmin. Their `kpropd.keytab`, `slapd.keytab` and `krb5_stash` are copied by hand from main's keytab volume (the `<replica-host>/` subdirectories) and KDB into `replica_initdb.d/`, which is mounted as `/initdb.d`.

### LDAP (`build/entrypoint.slapd.sh`, `build/etc/slapd/`)
- **cn=config** is built with `slapadd` from:
  1. `config_pre.ldif`
  2. the dist schemas in `LDAP_SCHEMA`
  3. `etc/slapd/add-schema/*` (built into the image)
  4. `/initschema.d/*.ldif` (bind-mounted from `config/ldap/schema.d`)
  5. `config_post.ldif`
  6. syncprov main/replica config
  7. `/initolc.d/*.ldif` modifications (bind-mounted from `config/ldap/olc.d`)

  This only runs when `cn=config.ldif` is missing. `slapd.d` has no volume by default, so it is rebuilt on every container start.
- **Data:** if `data.mdb` is missing and this is not a replica, slapd loads `/initdb.d/*.ldif` or `base-data.ldif`. For an empty DB, `LDAP_SUFFIX` must start with `o=` or `ou=`.
- **Auth:** the `olcAuthzRegexp` rules in `config_pre.ldif` map GSSAPI identities:
  - `*/admin` → `cn=admin,<suffix>`
  - `ldap/<host>` → `cn=syncrepl,<suffix>`
  - other principals → their `uid` entry

  Simple binds check passwords through saslauthd against Kerberos: user entries carry `userPassword: {SASL}uid@REALM`, which LdapCherry sets. Members of the group `cn=admin,<suffix>` get write access.
- **Replication:** a replica slapd authenticates to the provider with GSSAPI. It runs `kinit` with its keytab and renews the ticket via crond (`LDAP_KINIT_CRON`).

### LdapCherry (`build/Dockerfile.ldapcherry`)
- The Python version is set with the `PYTHON_VERSION` build arg (default `3.13`).
- `pip install -r requirements.txt` runs with `CFLAGS="-std=gnu17 -Wno-error=…"`. Keep these flags: without them, python-kadmV fails to compile under GCC 15, which defaults to C23.

### SimpleSAMLphp (`simplesamlphp/`)
- This is SimpleSAMLphp 2.x, built from the `-full` release tarball. nginx serves `/opt/simplesamlphp/public`.
- `config/` and `metadata/` are baked into the image (`COPY`), so edits need a rebuild.
  - Exception: `metadata/saml20-sp-remote.d/` is bind-mounted from `config/saml20-sp-remote.d`.
  - `saml20-sp-remote.php` holds the built-in "Local SP" test entry and then includes `saml20-sp-remote.d/*.php` in sorted order, one file per service provider.
  - Metadata uses the 2.x endpoint format (`[['Location' => …]]`).
- Runtime values are read with `getenv_docker()` (`getenv-docker.php`), which also supports `VAR_FILE` secrets.
- `Dockerfile.php` and `Dockerfile.nginx` each download the same SimpleSAMLphp release. Keep the `SIMPLE_SAML_PHP_VERSION`/`_HASH` build args identical in both files.
- Both images also copy the `localtheme` module, enabled with `SSP_THEME`, e.g. `localtheme:eqartheme`.
- Authentication source `docker-ldap` (`ldap:Ldap`) searches `LDAP_SUFFIX` on `ldap://slapd` with an anonymous search followed by a user bind. Its login page links to `${LDAPCHERRY_URL}/reset_password`.
- Mail goes out via SMTP (`SMTP_HOST`, `SMTP_PORT`, `SMTP_FROM`).
- **SAML signing cert.** On first start, when the `samlcert` volume has no `docker-saml.pem`, the entrypoint does one of two things:
  - if both `/initdb.d/saml-cert.crt` and `/initdb.d/saml-key.pem` exist, it imports them;
  - otherwise it generates a self-signed cert with the subject `SSP_SAML_CERT_SUBJECT` (default built from `REALM_NAME`).

### Local, untracked files
`.env`, `docker-compose.override.yaml`, `config/*` and `initdb.d/*` are git-ignored and hold deployment-specific data and secrets.
- `docker-compose.yaml` bind-mounts these `config/` paths:
  - `ldap/schema.d` and `ldap/olc.d` (slapd)
  - `saml20-sp-remote.d` (simplesamlphp)
  - `user_profile.mobileconfig` (ldapcherry)
- The override joins services to `prop-test-local`, mounts `initdb.d` for imports and publishes the KDC/kadmin ports.

## Conventions
Commit messages are prefixed with the component in brackets: `[slapd]`, `[Kerberos]`, `[LDAP]`, `[compose]`.
