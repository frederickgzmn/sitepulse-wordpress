# Remote management

SitePulse lets api.sitepulse.me watch and, step by step, manage a site's backups and its plugin, theme and WordPress core updates. This document is the contract between the plugin and the API; both repositories keep the same copy.

## When it is active

Remote management works on a site only when all of these are true:

1. The site has a SitePulse license (`sitepulse_license_key`), issued by `POST /api/website/website-request` as today. The plugin registers a site that has none yet when its administrator asks for a connection key.
2. Sending data to SitePulse is allowed (the plugin's External API setting).
3. Remote management is switched on for the site in the api.sitepulse.me dashboard, which takes the site's connection key (see "Connecting a site to an account").
4. The site administrator has not turned on **Block remote management** in SitePulse's settings.
5. The site has checked in.

Updates need nothing else. Backups need UpdraftPlus 1.26 or later, or BackWPup 5.x, installed and active: without one, the API does not queue backup commands and updates run without a backup first. The dashboard can install and activate one of the two on a site that has none (see "Installing a backup plugin").

The site checks in even when 3 and 4 are false, so the dashboard can show why remote management is off. Remote management is not available yet on multisite networks or when SitePulse Pro is active; those sites do not check in.

Out of scope for remote actions, by design: restoring or deleting backups, installing (other than UpdraftPlus or BackWPup from WordPress.org, see "Installing a backup plugin"), deleting or uploading plugins and themes, and backup storage credentials. Updates always come from WordPress's own update process (WordPress.org or a premium plugin's own updater), never from api.sitepulse.me.

## Signing

The license key is the shared secret, until the dashboard rotates the site's key (see "Key rotation"); from then on that key signs remote-management requests and responses instead of the license. The license never travels in remote-management requests; a rotated key travels once, in the check-in response that offers it.

The site endpoints accept 30 requests a minute per site (by its `X-SitePulse-Domain` and address) and 1,200 a minute per address, which many sites share on shared hosting; more get `429`.

### Site → API

Every request is a JSON `POST` with these headers:

| Header | Value |
|---|---|
| `X-SitePulse-Domain` | The site's host: lowercase, no scheme, `www.` prefix, port or path |
| `X-SitePulse-Timestamp` | Unix time in seconds |
| `X-SitePulse-Nonce` | 32 lowercase hexadecimal characters, new for every request |
| `X-SitePulse-Signature` | Lowercase hexadecimal HMAC-SHA256 of the canonical string, keyed with the license |

Canonical string, lines joined with `\n`:

```
POST
/api/website/remote/check-in
example.com
1760544000
5f0c2b1e9a7d4c3b8e6f1a2d3c4b5a69
<lowercase hex SHA-256 of the raw request body>
```

The API finds the site by its normalized domain, verifies the signature against the stored license, and rejects a request (HTTP 401) when the signature is wrong, the timestamp is more than 300 seconds away from its clock, or the nonce was already used in the last 10 minutes. A site that is blocked or cancelled on the API side gets HTTP 403.

A rejected request is answered `{ "success": false, "error": "<code>", "message": "<sentence>" }`, so the plugin can say what is wrong rather than only "HTTP 401":

| `error` | Status | Meaning |
|---|---|---|
| `malformed_headers` | 401 | The `X-SitePulse-*` headers are missing or malformed (a proxy on the site's server strips them) |
| `request_expired` | 401 | The timestamp is more than 300 seconds away from the API's clock: the site's server clock is off |
| `invalid_signature` | 401 | No site with that domain signs with that key: the site's license or signing key does not match the API's record for the domain (a cloned or moved site, a restored database, a changed license) |
| `request_replayed` | 401 | The nonce was already used in the last 10 minutes |
| `site_blocked` | 403 | The site's license is blocked or cancelled on the API side |

The API also writes each rejection to its log (`Remote management: request rejected`, a warning with the domain, the path, the code, the client address and whether the domain is a known site), at most once per domain and code every 10 minutes, so a misconfigured site that checks in every 5 minutes does not flood the log.

The plugin shows the reason in its connection box and check-in status: for `invalid_signature` it tells the administrator to set the site's SitePulse license to the one the dashboard shows for the site (its settings page lists it) and press Check connection, since with a non-matching key the site cannot disconnect by itself. Plugin 1.5.3 and later first registers the site again on its own, by proving that it runs on the domain (see [Registering again without the license](#registering-again-without-the-license)): a site without a license does so with its next site report; a site whose license or rotated key does not match the API's record does so at once the first time a check-in is refused with `invalid_signature`, with every site report while it stays refused, and at once when one of the connection buttons is refused with `invalid_signature`. When that fails, the connection box says why: the API's own sentence when it refused the report, or that SitePulse must be able to open the site's home page over HTTPS from the internet.

### Registering again without the license

`POST /api/website/website-request` refuses to re-key a domain that is already registered unless the request carries the domain's current license (`website_ownership_required`, 403): otherwise anyone naming a domain could take over its record. A site whose license is not the one in the record (a reinstalled plugin, a restored database, a cloned site carrying another domain's key) proves instead that the request comes from the domain itself:

1. The plugin generates a one-time token (32 to 128 characters of `A-Z a-z 0-9 _ -`), keeps it until the request returns (15 minutes at most) and sends it as `registration_proof` with the request.
2. While it keeps the token, the plugin answers `GET https://<site>/?sitepulse_registration_proof=1` with the token's lower-case hexadecimal SHA-256 digest alone as `text/plain`; without a token it answers as for any other page. Either answer carries `Cache-Control: no-store`, and the plugin tells page-cache plugins not to keep it (`DONOTCACHEPAGE`). The plugin reads the token from the database, not from the object cache: the check arrives in another PHP process, which may not share a persistent object cache with the one that registers.
3. The API resolves the host the site sent (and the same host without `www.`), refuses private or unresolved addresses, fetches that URL over HTTPS (port 443, the host's root path) pinned to the resolved address without following redirects, and compares the body with the digest of the token it received. On a match the request is treated as the site's own: the domain is re-keyed and `new_license` is returned as for any registration; the abuse-prevention schedule of a known domain still applies. Otherwise the 403 above is returned and nothing changes.

The response of `/?sitepulse_registration_proof=1` is public but useless to anyone else: it is a digest, so a bystander who reads it while a registration is in flight cannot send the token it was made from, and only the request that carries that token re-keys the domain. A development API with `REMOTE_MANAGEMENT_WAKE_PRIVATE_HOSTS=true` also checks private hosts, over HTTPS without certificate verification and then plain HTTP.

The plugin (1.5.3 and later) sends a proof with every registration it makes without a license, with every site report while its last check-in was refused with `invalid_signature` (see "A site that holds its license but not its rotated key" below), and once more when a request that carried a license but no proof is refused with `website_ownership_required` (403) or `pro_endpoint_required` (409). A refusal of a request that carried a proof is not retried: the site tries again with its next site report. A site whose license and signing key the API accepts sends no proof and keeps no token. The API fetches the proof only when it needs it: when it would otherwise refuse the request, or when the request carries the record's current license and the record holds a rotated signing key. A proof sent for a new domain, or with the current license of a record without a rotated key, is not fetched.

A registration the site proved is answered `200` with `"success": true` and the new license in `new_license` (a string), whatever key the request carried; the `message` says that the site proved it runs on the domain. (Without a proof, a wrong key for a domain the API does not know yet is still answered `"success": false` with a `new_license`, as before.)

**`remote_signing_key`.** A `200` answer to a request that carried a `registration_proof` says which key signs the site's remote management requests from now on:

- `"remote_signing_key": "license"`: the record of the license the site now holds (the one it sent, or the one the answer issues) has no rotated signing key. The site signs with its license and deletes a rotated key it still stores.
- `"remote_signing_key": "proof"`: the API verified the proof and the record held a rotated, pending or previous signing key. Those keys are gone, and the site's signing key is now the key made from the proof: the lower-case hexadecimal HMAC-SHA256 of the text `sitepulse-remote-signing-key-v1`, keyed with the token the request sent as `registration_proof` (for the token `a0B1c2D3e4F5a6B7c8D9e0F1a2B3c4D5a6B7c8D9e0F1a2B3c4D5e6F7a8B9c0D1`: `a7e6867d676e2f18ed034d97364812a4299ffcb654421e714dc61944b1c0bca2`; both repositories test this example). The site stores that key as its rotated key.
- No `remote_signing_key`: the answer says nothing about keys and the site keeps what it has. The record holds a rotated key that this request did not replace, or the API is one from before this field.

A request without a proof, and a refused one, are never answered with the field. It tells its reader nothing new: `license` is only said to a request that carried the record's license or was just issued it, and that requester can sign with the license anyway; `proof` names no key, and only the sender of the token can make it.

**Remote management keys.** A site that proves itself no longer has the signing key the dashboard may have rotated (see "Key rotation"): it was lost with the license, or belongs to the copy the site was restored from. The API does not answer that by going back to the license. A key is rotated because the license may have leaked, the license does not change with the rotation, and the license a proven registration issues is often the same one again (a free license is derived from the domain and the address the site registers from): whoever holds the license would sign for the site again. So, in the same database transaction that stores what the report changes (the new license, when one is issued), the API replaces the site's rotated, pending and previous signing keys by the key made from the proof, which only the site and the API can make: the site serves the token's digest alone, and the token travels once, in the report. From then on every earlier key (the license, a rotated key, a copy of the site on another server that still holds them) is refused with `invalid_signature`. A site whose record holds no rotated, pending or previous key signs with its license as before. The plugin changes its stored key (option `sitepulse_remote_key`) only on the API's word, as `remote_signing_key` says; without that field it keeps the key, whatever license the answer brings. Everything else the dashboard set for the site stays: whether remote management is on, its roles, its backup choice, its branding, its history. A request that is refused, a report or renewal whose proof is not verified, and a request without a proof leave the keys untouched on both sides. The API logs `Remote management: signing key replaced after a proven re-registration` (a warning with the domain). The dashboard can rotate the key again at any time, as for any site.

**A site that holds its license but not its rotated key.** The site report of such a site is accepted (its license is right), so it is never refused at the report, while its signed check-ins are refused with `invalid_signature`. This happens to a site whose database was restored from before a rotation (once the 7 days of the previous key are over), to a site whose plugin was deleted on the Plugins screen and installed again (deleting the plugin removes the rotated key and keeps the license), and to a copy of a site on a new domain that still stores the rotated key of the site it was copied from. Plugin 1.5.3 gets out of it by itself:

1. After a check-in refused with `invalid_signature`, the site's reports carry a `registration_proof` from the start, together with the license. The first time a scheduled check-in is refused this way the site sends that report at once, and checks in once more when the report was answered with `remote_signing_key` or a new license; a site that stays refused sends no extra report (the next one is its scheduled report, every 6 hours), so there is no loop. A scheduled report that is answered with `remote_signing_key` while the site was refused is followed by one check-in at once, so the dashboard has the site back and the next report is a plain one. The connection buttons do the same when they are refused.
2. The request carries the record's current license. When the record holds a rotated signing key, the API fetches the proof; when the site serves it, the API replaces the keys as above and answers the report as usual plus `"remote_signing_key": "proof"`. The license does not change unless the report would have changed it anyway (an expired license).
3. When the record holds no rotated key (the copy on a new domain; a rotation the site has not confirmed yet does not count, because the license still signs until then), the API fetches nothing and changes nothing, and answers with `"remote_signing_key": "license"`: the site deletes the foreign key it stores, signs with its license, and a pending rotation goes on at its next check-in.
4. When the proof is not verified, the report is answered exactly as without a proof and nothing changes.

The license alone never replaces a rotated key, and never signs again after a proof. Whoever holds only the license can send these requests, but the proof is read from the home page of the domain, which they do not serve: the request is then a plain report, as it was before, and the rotated key stays. The same holds for an old copy of the site on another server that still holds the license. And when the real site proves itself (also after somebody used its license to have the record re-keyed, which this endpoint allows the holder of the record's license), the new signing key is made from that site's proof, not from the license. During the 7 days in which the previous key still works, a restored site is not refused at all: its check-in is accepted and offers the rotated key again.

**Deploy order.** Neither order leaves a site stuck. An API from before `remote_signing_key` ignores a proof sent with the record's license, and re-keys a site whose license differs while it keeps the rotated key; the plugin keeps its stored key in both cases, because that API never says which key signs, so a site whose check-ins work keeps working. A site that stays refused against such an API (it has lost a key that API still holds) goes on sending the proof with its reports and is repaired by its first report after the API is updated, or at once by "Check connection". Plugin 1.5.2 and earlier never send a proof with a license and are answered as before.

**A domain with two records.** A domain registered before domains were normalized can have a second record under the host as it was sent (`www.`). The API looks at the record under the normalized domain and at the record under the host as the site sent it, and uses the one that carries the license the request presents, so a site that sends its host with `www.` is not refused when its license belongs to either record; when no record carries it, the record under the normalized domain is the one a proven registration re-keys. A site that sends its host without `www.` is matched with the record without `www.` alone. The site's check-ins are accepted under the host with or without `www.`.

**What the proof cannot do.** The digest is read from the root of the host over HTTPS on port 443, without following redirects, so only whoever serves that host's home page can prove it. The check cannot pass for a site that is HTTP-only or has a certificate the API does not trust, for a WordPress installed in a subfolder of a host whose root is another site (its record is the host's), while a login, WordPress's maintenance mode, a page cache that ignores query strings or a firewall that blocks the API stands in front of the home page, or on a server that cannot answer a second request while WP-Cron sends the report (a single PHP worker). Such a site is still refused and nothing changes; it registers with a later site report once the obstacle is gone, or its administrator enters the license in the plugin's connection box (which helps a site whose license is not the record's, not one that lost its rotated key). A copy of the site on another server cannot prove the domain either, because the domain does not serve the token that copy made up. The requests of a proof count toward the endpoint's limit of 10 requests a minute per address. A site that is refused at the report sends two requests for one report (the refused one, then the one with the proof); a site whose check-in was already refused sends one, with the proof from the start. Of many refused sites behind one address that report in the same minute, five to ten register, and the others are answered 429 and try again with their next report. A cache that ignores both query strings and `no-store` can keep the digest as the site's home page for as long as it keeps pages, when the check is the request that fills it.

The same proof moves a site off the discontinued SitePulse Pro plugin. A domain whose record is a SitePulse Pro site is refused by this endpoint with `pro_endpoint_required` (409), because a free registration must not overwrite a Pro site's license. With a verified proof and no Freemius key (`sk_...`) the record becomes a free site with a new free license, in one write, keeping its identity and history, and the request is answered `200` with `"success": true`, `new_license` (a string) and `next_scan_at` (the start of next month, as for every re-registered domain). What Freemius reported about the Pro license (cancelled, expired, the install) is cleared from the record, the rotated remote management keys are replaced as above, and the site is connected to the license that owned it when that license is on a paid plan, active and has a free place, so it stays in its owner's dashboard account as one of that license's connected sites; otherwise it leaves the account and its owner connects it again with a connection key (see "Connecting a site to an account"). A site already connected to an account stays in that account. A Pro site whose license is blocked stays refused (409) and is not asked for its proof: the block is lifted in Freemius, not by changing plugins. The API repository's `docs/pro-plugin-retirement.md` has the details.

### API → site

Every response carries:

| Header | Value |
|---|---|
| `X-SitePulse-Timestamp` | Unix time in seconds |
| `X-SitePulse-Signature` | Lowercase hexadecimal HMAC-SHA256, keyed with the license, of `<request nonce>\n<timestamp>\n<lowercase hex SHA-256 of the raw response body>` |

The plugin ignores a response whose signature does not match, whose timestamp is more than 300 seconds away, or that is not bound to the nonce it sent. Binding the response to the request nonce means a recorded response cannot be replayed.

### Test vector

Both repositories test their signing code against this example:

| Input | Value |
|---|---|
| License | `sk_test_license_0123456789` |
| Request | `POST /api/website/remote/check-in`, domain `example.com`, timestamp `1760544000`, nonce `5f0c2b1e9a7d4c3b8e6f1a2d3c4b5a69`, body `{"schema":1}` |
| Request signature | `633c6b913e4b6653592e94e7980dd55c8e66bc4834fb4abd32e7739c1ada1603` |
| Response | timestamp `1760544060`, body `{"success":true}` |
| Response signature | `e5be8c72903694dda6265dd3fa13f7d3929d34662b8e8fd748fcd8f3487e1b14` |

## Endpoints

All paths are under `https://api.sitepulse.me`. The plugin can point at another API with the `SITEPULSE_REMOTE_API_BASE` constant (for development only).

### `POST /api/website/remote/check-in`

Called every `check_in_seconds` (5 minutes while active, hourly otherwise). The plugin keeps `check_in_seconds` between 1 minute and 1 day and `inventory_seconds` between 1 hour and 1 week, and checks in at once when the site administrator changes the block switch, asks for a connection key or checks the connection, and when its key was used (see "Connecting a site to an account").

```json
{
  "schema": 1,
  "plugin_version": "1.5.0",
  "wp_version": "7.1.2",
  "blocked": false,
  "backup_provider": { "id": "updraftplus", "version": "1.26.5", "supported": true },
  "backup_providers": [
    { "id": "updraftplus", "version": "1.26.5", "supported": true },
    { "id": "backwpup", "version": "5.7.8", "supported": true }
  ],
  "cron": { "url": "https://shop.example/wp-cron.php", "disabled": false, "late": 40 },
  "wp_admin": { "reachable": true, "status": 302, "login_status": 200, "ms": 184, "error": null, "checked_at": "2026-10-18T22:10:00Z" },
  "features": ["safe_update", "install_backup_plugin"]
}
```

`features` lists what the plugin runs beyond the commands every version runs: `safe_update` means it runs safe updates (`backup_parts` and `safe_update` in update commands, the visual check before the update, `restore_backup` and `rollback_item`; see "Safe updates"). The API offers safe updates only to a site whose last check-in reported it, and the status (`POST /api/portal/remote-management`) repeats it in `site.features`; older plugins send no `features`. `install_backup_plugin` means it runs the command of that name (see "Installing a backup plugin"), which the API queues only for a site that reported it. `cron` (plugin 1.5 and later; see "WP-Cron") is the site's `wp-cron.php`, whether `DISABLE_WP_CRON` is set, and `late`, the seconds the most overdue scheduled task had waited at the check-in. `wp_admin` (plugin 1.5 and later; see "wp-admin reachability") is the plugin's last check that the site's own server can reach its wp-admin. `backup_providers` lists every active backup plugin; `backup_provider` is the one SitePulse manages, or `null` when neither UpdraftPlus nor BackWPup is active. With both active, SitePulse manages the one picked in the dashboard (`remote_management.backup_provider` below) while it is active and supported; otherwise the supported one with the most recent successful backup, and UpdraftPlus when neither has one. Response:

```json
{
  "success": true,
  "remote_management": { "enabled": true, "active": true, "check_in_seconds": 300, "inventory_seconds": 21600, "backup_provider": null },
  "commands": [
    { "id": "01JABCDEF0123456789ABCDEFG", "type": "refresh_inventory", "args": {}, "expires_at": "2026-10-15T18:15:00Z" }
  ]
}
```

`enabled` is the dashboard switch; `active` also requires no local block (the site has checked in, with this request). `backup_provider` is the backup plugin picked in the dashboard (`updraftplus`, `backwpup`) or `null`. Commands are only returned while `active` is true. A delivered command moves from `queued` to `sent`.

While a key rotation is pending (see "Key rotation"), `remote_management` also holds `new_key`, the site's next signing key (32 to 128 characters). It is sent whether or not remote management is active.

### `POST /api/website/remote/key`

Confirms a key rotation. The plugin sends `{ "schema": 1 }` signed with the **new** key it received at check-in. The API then makes that key the site's signing key and answers `{ "success": true }`, signed with the new key. The plugin stores the new key (option `sitepulse_remote_key`) only after this answer; until then it keeps signing with the old key, and the API keeps offering the new one at each check-in. Asking again with the new key after it was confirmed also succeeds, so a lost answer is harmless. A request signed with a key that is not pending or newly confirmed gets 409 `no_rotation_pending`.

### `POST /api/website/remote/inventory`

Sent when remote management becomes active, every `inventory_seconds`, after any update, plugin or theme change, and for a `refresh_inventory` command.

```json
{
  "schema": 1,
  "collected_at": "2026-10-15T18:00:00Z",
  "site": { "wp_version": "7.1.2", "php_version": "8.2.27", "db_version": "8.0.35", "multisite": false, "locale": "en_US", "timezone": "Europe/Madrid", "disk_free": 52428800000 },
  "updates": {
    "can_update": true,
    "reason": null,
    "core": { "current": "7.1.2", "offers": [{ "version": "7.1.3", "type": "minor" }], "auto_update": "minor" },
    "plugins": [
      { "file": "elementor/elementor.php", "name": "Elementor", "version": "3.30.1", "active": true, "auto_update": false,
        "update": { "version": "3.31.0", "requires_wp": "6.6", "requires_php": "7.4", "tested": "7.1", "download": true } }
    ],
    "themes": [
      { "stylesheet": "astra", "name": "Astra", "version": "4.11.0", "active": true, "auto_update": false, "update": null }
    ],
    "translations_pending": 3,
    "management_tools": [{ "id": "managewp", "name": "ManageWP Worker" }],
    "job": { "command": "01JABCDEF0123456789ABCDEFG", "kind": "plugin", "phase": "updating", "done": 1, "total": 3, "started_at": "2026-10-16T01:00:05Z" }
  },
  "backups": {
    "provider": { "id": "updraftplus", "version": "1.26.5", "supported": true },
    "schedules": [
      { "name": "Files", "contents": ["files"], "frequency": "weekly", "next": "2026-10-19T02:00:00Z", "keep": 4, "destinations": ["googledrive"] },
      { "name": "Database", "contents": ["database"], "frequency": "daily", "next": "2026-10-16T02:00:00Z", "keep": 14, "destinations": ["googledrive"] }
    ],
    "running": { "name": "", "progress": null, "stage": "clouduploading" },
    "last": { "time": "2026-10-15T02:00:00Z", "ok": true, "errors": 0, "warnings": 1 },
    "next": "2026-10-16T02:00:00Z",
    "recent": [
      { "time": "2026-10-15T02:00:00Z", "contents": ["database", "files"], "size": 52428800, "destinations": ["googledrive"], "label": "" }
    ]
  }
}
```

`site.timezone` is the site's time zone (a name such as `Europe/Madrid`, or an offset such as `+02:00`); `site.disk_free` is the free space in bytes where WordPress writes updates, or `null` when the server does not tell. `updates.management_tools` lists other tools that also update or manage the site: active ManageWP Worker, MainWP Child, InfiniteWP Client, Jetpack, Easy Updates Manager, WP Umbrella, BlogVault, WP Remote or Companion Auto Update, and hosts that manage updates themselves (WP Engine, Kinsta, Pantheon, WordPress.com, GoDaddy Managed WordPress, Flywheel). `updates.job` is the update SitePulse is running (see "Update commands"), or `null`.

`reason` explains `can_update: false`: `file_mods_disabled` (`DISALLOW_FILE_MODS`) or `filesystem_credentials` (WordPress needs FTP credentials to write files). `core.auto_update` is `major`, `minor` or `disabled`, as WordPress decides it from its constants, options and filters. `update.download` is `false` when a premium plugin's license provides no download package. Response: `{ "success": true }`.

`backups` is `null` without UpdraftPlus or BackWPup, holds only `provider` when that version is not supported, and holds `provider` and `"error": "status_unavailable"` when the backup plugin failed while it was read. Otherwise:

| Field | Meaning |
|---|---|
| `schedules` | UpdraftPlus has one schedule for files and one for the database; BackWPup has one per job ("Backup now" jobs are left out). |
| `schedules[].contents`, `recent[].contents` | `database`, `files`; BackWPup jobs can also have `content_export`, `plugin_list` (a job that saves only the list of installed plugins; the list a files job saves goes with its `files`) and `database_check`. A BackWPup archive holds what its name says (BackWPup names an archive after the job types it saved), or what its job saves now when the name does not say. |
| `schedules[].frequency` | The plugin's own value (UpdraftPlus: `every4hours`, `every8hours`, `twicedaily`, `daily`, `weekly`, `fortnightly`, `monthly`; BackWPup: `hourly`, `daily`, `weekly`, `monthly`, or `custom`), or `manual` when the backup is not scheduled. |
| `schedules[].keep` | Backups the plugin keeps; for BackWPup the folder destination's limit, `null` when unknown. |
| `schedules[].destinations`, `recent[].destinations` | Storage methods, lowercase (`googledrive`, `s3`, `dropbox`, ...). UpdraftPlus lists only remote storage, so an empty list means the backups stay on this server; BackWPup lists `folder` for this server. |
| `running` | `null` when no backup is running. `progress` (percent) is `null` for UpdraftPlus; `stage` is the plugin's own step name. |
| `last` | The newest finished backup, or `null`; a running backup is not finished. For BackWPup, `ok`, `errors` and `warnings` are `null` when its log cannot be read, and a job that ended without the archive it was to make (one that was aborted: BackWPup logs that as a warning, not an error) is not `ok`. |
| `next` | The next scheduled backup of any schedule, or `null`. |
| `recent` | The 10 newest backups. A BackWPup storage lists every archive it holds, whichever job made it: each archive is listed once, under the job that made it (BackWPup names archives after their job), or under the first job that lists it when no job can claim it. |

### `POST /api/website/remote/events`

Up to 50 events per request, oldest first. Event `id`s are UUIDs; the API ignores ids it already stored, so a retry never duplicates events.

```json
{
  "events": [
    { "id": "6f1d0c3e-6c0a-4a43-9a52-0d8f3a6b2c11", "type": "update.completed", "occurred_at": "2026-10-15T18:02:11Z",
      "data": { "kind": "plugin", "initiator": "user", "items": [{ "id": "elementor/elementor.php", "from": "3.30.1", "to": "3.31.0", "ok": true }] } }
  ]
}
```

| Type | `data` |
|---|---|
| `update.completed` | `kind` (`plugin`, `theme`, `core`, `translation`), `initiator` (`user`, `auto`, `sitepulse`), `items` with `id`, `from`, `to`, `ok` |
| `plugin.activated`, `plugin.deactivated` | `file`, `name`, `version` |
| `theme.switched` | `stylesheet`, `name`, `version`, `previous` |
| `backup.completed` | `provider`, `ok` (for BackWPup, also `false` when the job ended without the archive it was to make), `errors`, `warnings`, `size`, `time` |
| `backup_provider.changed` | `provider` (object or `null`) |
| `update.impact` | `kind`, `id`, `name`, `from`, `to`, `updated_at`, `before` and `after` (`{ "day", "ms", "loads" }`, `after` `null` when `reason` is `missed`), `measured`, `reason` |
| `performance.daily` | `day`, `ms`, `loads`, `top` (up to 5 `{ "kind", "id", "ms" }`) |
| `error.fatal` | `message`, `file`, `line`, `source` (`{ "kind", "id" }`), `count`, `first_at`, `last_at` |

Response: `{ "success": true, "accepted": 1 }`.

**Limits.** A request body over 1 MB gets 422, which the plugin answers by dropping the batch. The API trims `message` to 300 characters, `items` to 200 and `top` to 5, stores an event whose `data` is still over 64 KB as `{ "truncated": true }`, and never stores an `occurred_at` later than the moment the event arrives. It stores at most 5,000 events per site a day, and none for a site whose remote management is not active; those are still accepted (counted out of `accepted`), so the plugin removes them from its queue.

**Performance figures.** SitePulse's profiler keeps each callback's time in fixed UTC days. A figure for a day (`ms`) is the sum, over the code it covers, of each callback's own time per page load it ran on, in milliseconds; `loads` is the most page loads any of those callbacks ran on that day. Code is attributed by file: a plugin's folder (or its file, for a single-file plugin), a theme's folder, or `wp-includes` and `wp-admin` for WordPress core. SitePulse's own code never counts.

- `update.impact`: when a plugin, theme or core update finishes while remote management is active (SitePulse's own, WordPress's automatic updates, or one made in wp-admin), the plugin keeps the item's figures for the full UTC day before the update (`before`). At its first check-in on the second UTC day after the update, it sends the figures for the full day after it (`after`). `measured` is `true` when both days have at least 20 page loads; otherwise `reason` is `not_enough_traffic`. `reason` is `missed` when the site did not check in during that second day, which is the only day those figures can be read. A later update of the same item replaces a pending measurement. SitePulse's own updates and translations are not measured. `day` is a date (`2026-10-14`), `updated_at` a UTC time.
- `performance.daily`: once per UTC day, for the previous full day: the figures for all code (`ms`, `loads`) and the five sources taking the most time (`kind` `plugin`, `theme` or `core`; `id` the plugin folder, theme stylesheet or `core`). Not sent for a day without page loads, for example while monitoring was paused.
- `error.fatal`: PHP fatal errors SitePulse's error log recorded since the last check-in, grouped by message, file and line. `message` is the first line, at most 300 characters; `file` is relative to the WordPress folder; `source.kind` is `plugin`, `theme`, `core` or `other` and `source.id` the plugin folder or theme stylesheet (`null` otherwise). At most 10 per check-in. Errors from before remote management was active are not sent.

### `POST /api/website/remote/command-result`

```json
{ "id": "01JABCDEF0123456789ABCDEFG", "status": "done", "result": { "inventory_sent": true }, "error": null }
```

`status` is `done` or `failed`; `error` is a short machine-readable code (`unsupported_command`, `expired`, `inventory_failed`, …). Response: `{ "success": true }`. The API ignores results for commands that already finished.

A command that answers later (the update commands) is first reported as `{ "id", "status": "running", "result": null, "error": null }` when the site starts it; the API records `started_at` and moves it from `sent` to `running`. The final `done` or `failed` is accepted from `sent` or `running`.

## Connecting a site to an account

A site is set up in a dashboard user's account with its **connection key**, as a ManageWP site is: the site's administrator gets the key from the plugin (Settings → Remote management → Get connection key) and the user enters it in the dashboard (Remote Management → Connect a site), with the site's address. For a site already in the user's account, the dashboard asks only for the key. The API then, in one step:

1. connects the site to the user's paid plan the user picked, within the plan's connected-site limit, when it is not in the user's account yet (it has none of the user's licenses and is connected to none of them); the site then appears in that account (sites, remote management, MCP) like a site an administrator connected in Backpack;
2. turns remote management on, with the user as `enabled_by` (a site with roles needs the user to be a `manager`), and, for a site that has checked in, queues a `refresh_inventory` command requested by the user;
3. wakes the site with `sitepulse_check_in=1` (see "WP-Cron"), so it checks in and sends its inventory at once instead of at its next scheduled check-in. While the command waits, the API wakes the site every minute, so a site it could not reach at first is set up as soon as it answers.

- A key is `spc_` and 40 random characters; the API keeps only its SHA-256 hash, one per site. A new key replaces the previous one, and setting the site up deletes it, so each key works once.
- Before it asks for a key, the plugin registers a site that has no license yet, and checks in, so the API can wake it once the key is used.
- While it shows a key, the plugin's settings page asks every few seconds whether the key was used (`has_key` below), for up to 15 minutes, and checks in at once when it was. A site the API cannot reach (behind a firewall, or on a development machine) is set up that way, or at its next check-in.
- A site belongs to one account: a site connected to another account is refused until its administrator disconnects it in the plugin. SitePulse administrators can still connect a site to more plans in Backpack.
- Pro sites (`type` `pro` or `is_pro`) are not connected: they already appear for the account that owns their license.
- In Backpack (Remote Management → Remote Sites), administrators of SitePulse see every site's remote management and can turn it off, turn it back on for a site whose key was used before, or on for a site whose domain the API lists in its `REMOTE_MANAGEMENT_ADMIN_DOMAINS` setting and that an administrator connected to an active paid plan in Backpack (a client who asked for it), never for a site whose administrator blocks it, rotate its signing key, revoke an unused connection key and disconnect the site from every account. Each action is logged with the administrator who made it.
- Only the key turns remote management on: `remote-management/update` answers 422 to `enabled: true` for a site where it is off. Turning it off needs no key.
- Disconnecting in the plugin removes every connection of the site and switches remote management off for it, which cancels the commands still queued.

The plugin calls these with license-signed requests (see "Signing"), with an empty body:

| Endpoint | Response `data` |
|---|---|
| `POST /api/website/remote/connection` | `{ "connectable", "reason", "has_key", "connections": [ { "account", "plan", "connected_at" } ] }` |
| `POST /api/website/remote/connection/key` | the same, and `key`: a new connection key, shown this once |
| `POST /api/website/remote/connection/disconnect` | the same, after disconnecting |

`connectable` is `false` for a Pro site, with `reason` `pro_site`. `account` is the email of the dashboard user who connected the site, masked (`j***@agency.example`), or `null` when SitePulse connected it; `plan` is the plan's name.

The dashboard calls these with signed portal requests (see "Dashboard (portal) endpoints"); those that change something are accepted once:

| Endpoint | Body | Response |
|---|---|---|
| `POST /api/portal/site-connections` | `license_keys` (the user's licenses) | `data.plans`: `[ { "license_key", "plan", "active", "used", "limit", "remaining", "sites" } ]` for the licenses the API knows; `active` is whether the plan may connect sites now (paid, not cancelled, blocked or expired) and `sites` are the connected domains |
| `POST /api/portal/site-connections/connect` | `email`, `license_keys` (the user's licenses), `license_key` (the plan for a site not in the user's account yet), `domain`, `connection_key` | Sets the site up (see above). `data`: `{ "domain", "connected", "wake", "status", "plans" }`: `connected` is whether the site joined the account now, `wake` how the wake went (as `cron.wake` in "WP-Cron") and `status` the site's remote management status (as `POST /api/portal/remote-management` answers it). 422 with a message for the user when the key does not match the site, the site is Pro or in another account, no plan was picked for a site not in the account, the plan is not active or is full, or the user's role does not allow it |
| `POST /api/portal/site-connections/disconnect` | `license_keys` (the user's licenses), `domain` | `{ "success": true }` after disconnecting the site from those plans; 404 when it is connected to none of them |

## Commands

| Type | `args` | Phase |
|---|---|---|
| `refresh_inventory` | none | 1 |
| `backup_now` | `what`: `full` (default), `database`, `files`, or `plugins` or `themes` (that folder and the database) | 2 |
| `cancel_backup` | none | 2 |
| `apply_backup_preset` | `preset_id`, `name`, `preset` (the API fills these from a saved preset) | 2 |
| `update_plugins` | `plugins` (1–50 plugin files), `backup_first` (default `true`), `backup_wait` (minutes, 5–240, default 60); from a safe update also `backup_parts` (`["plugins"]`) and `safe_update` (its id); after waiting for a safe update that backed up the plugins, `backup_first: false` and `backup_reused` (see "Safe updates") | 3, 5 |
| `update_themes` | `themes` (1–50 stylesheets), `backup_first`, `backup_wait`; from a safe update also `backup_parts` (`["themes"]`) and `safe_update`; after waiting for a safe update that backed up the themes, `backup_first: false` and `backup_reused` | 3, 5 |
| `update_core` | `version`, `backup_first`, `backup_wait` | 3 |
| `set_auto_updates` | `kind` (`plugin` or `theme`), `items` (1–200), `enabled` | 3 |
| `restore_backup` | `safe_update`, `provider` (`updraftplus`), `job` (the backup's nonce), `kind` (`plugin` or `theme`), `item` | 5 |
| `rollback_item` | `safe_update`, `kind`, `item`, `version` (the version installed before the safe update) | 5 |
| `install_backup_plugin` | `provider`: `updraftplus` or `backwpup` | 6 |

Only a safe update queues `restore_backup` and `rollback_item` (see "Safe updates"); `commands/create` does not accept them.

### Backup commands

All three answer `no_backup_plugin` when no supported backup plugin is active (the API does not queue them for a site that reported none, and a rollout skips such a site) and `backup_plugin_error` when the backup plugin fails while running the command. After a successful one, the plugin sends a fresh inventory in the same check-in. Results always carry `provider`.

| Command | Result when `done` | Errors |
|---|---|---|
| `backup_now` | `what`, `job`: UpdraftPlus's backup nonce, or the BackWPup job id | `backup_running` (a backup is running or already queued), `invalid_arguments`, `start_failed` (BackWPup did not start its job within 10 seconds) |
| `cancel_backup` | `cancelled`: how many running or queued backups were stopped (0 when none) | |
| `apply_backup_preset` | `preset`: its name, `schedules`: the backup schedules afterwards (as in the inventory), `created`: BackWPup jobs created | `invalid_preset` |

- **UpdraftPlus** `backup_now` queues UpdraftPlus's own "Backup Now" (labelled "SitePulse") as a one-off WordPress cron event, so it starts at the next cron run and uses the storage set up in UpdraftPlus. `plugins` and `themes` back up the database and only that folder. `cancel_backup` stops running jobs the way UpdraftPlus's "Delete" link does and removes backups SitePulse queued that have not started.
- **BackWPup** `backup_now` runs BackWPup's own "Backup Now" job, which, like its button, keeps the archive on this server; for `plugins` and `themes` the job saves the database and only that folder. `cancel_backup` aborts the running job, which BackWPup ends with a warning and without its archive: it is reported as a backup that is not `ok`.

### Installing a backup plugin

`install_backup_plugin` installs UpdraftPlus or BackWPup on a site that has no backup plugin SitePulse can use, and activates it. It is built so that it can install nothing else and leaves a site that it cannot check as it is:

- **Two plugins, by name.** The command carries only `provider`, `updraftplus` or `backwpup`. The plugin keeps the list of the two itself, with each one's WordPress.org slug and main file; any other argument (an address, a file, a version) is ignored, and any other `provider` answers `invalid_arguments`. api.sitepulse.me never sends code or the address of a package.
- **WordPress.org's package, WordPress's installer.** The plugin asks WordPress.org for the plugin's current release, as the "Add Plugin" screen does, and accepts only a package at `https://downloads.wordpress.org/plugin/<slug>[.<version>].zip` (`no_package` otherwise). WordPress's own upgrader downloads, verifies and unpacks it, and never replaces a plugin that is already there.
- **Only what the site can run and SitePulse can use.** A release that needs a newer PHP or WordPress is not installed (`requirements`), nor one SitePulse could not back the site up with (`unsupported_version`: an UpdraftPlus before 1.26, a BackWPup that is not 5.x).
- **A plugin that is already installed is only activated**, also in another folder (a copy uploaded by hand, a premium edition); one that is already active is left as it is, and the command is `done`. An inactive copy SitePulse could not back the site up with (an UpdraftPlus before 1.26, a BackWPup that is not 5.x, a copy whose version cannot be read) is not activated and not replaced: the command answers `outdated_copy` before anything is checked or changed, and the site's administrator updates or deletes that copy.
- **One backup plugin.** The API does not queue the command for a site that reported a supported backup plugin (409), and the plugin answers `backup_plugin_active` when the other supported one is active.
- **Checked before and after.** The plugin first loads the site's pages as before an update (see "Update commands", step 4): a site that already fails, or cannot load its own home page, gets nothing installed (`site_unhealthy`, `health_check_unavailable`, with the failing pages in `problems`). A site in maintenance mode, whose pages answer 503, is such a site. After the activation it loads them again; when a page breaks, or SitePulse's error log has a fatal error in the plugin's files, the plugin is deactivated again (`health_check_failed`, with `problems`).
- **A failed activation changes nothing else.** WordPress loads a plugin before it records it as active: a plugin whose code fails, or that WordPress refuses, stays inactive (`activation_failed`, with WordPress's or PHP's `message`).
- **Interrupted requests.** The command runs once, in a WordPress cron request, like a recovery. When that request ends before it answers (a PHP time limit, a fatal error), the next cron run does not try again: it deactivates a plugin that was activated but not checked and answers `interrupted`, or `activation_failed` when the activation itself ended the request.

It shares the rules of the update and recovery commands: the same checks at its receipt (`cannot_update`, `not_enough_disk`, `update_running`), one of them at a time on a site, `running` reported when it starts, a `command-progress` report with phase `installing`, `expired` when it could not start within 60 minutes of its receipt (from then on it no longer counts as running on the site, so that a site whose WP-Cron does not run is not left answering `update_running` to every later update, recovery or installation; the next `install_backup_plugin` the site receives answers the old one as `expired`), `blocked` when the site's administrator blocked remote management before it started (the API also ends a queued `install_backup_plugin` as `failed` with `blocked` at the check-in that reports the block, so it is not installed later, once the block is lifted), 6 hours for its result, and held while a safe update runs or waits for a choice. Only a `manager` may queue it. The API refuses it (409, with a message for the user) when the site's plugin does not report `install_backup_plugin`, when the site already reported a supported backup plugin, when WordPress cannot write files on the site (`can_update` false in its inventory), and while another `install_backup_plugin` of the site is queued or running. Rollouts do not take it.

The status (`POST /api/portal/remote-management`, as `backup_install`) and `updates/overview` (as each site's `backup.install`) tell the dashboard whether it may ask now: `{ "available", "reason", "last" }`. `reason` is `null` when it may, or `not_active`, `plugin_too_old` (the site's SitePulse plugin does not report `install_backup_plugin`), `has_backup_plugin`, `cannot_update` or `installing` (one is queued or running). `last` is the site's newest `install_backup_plugin` command, or `null`: `{ "id", "provider", "status", "error", "message", "problems", "requested_by", "created_at", "finished_at" }`, with `message` and each of up to five `problems` cut to 300 characters. When a command is `done` with a plugin that is active and supported, the API takes it as the site's `backup_provider` at once, so its backups can be asked for right away; the site's next check-in reports it itself. After every `done`, the API also queues `refresh_inventory` for the user who asked, so the plugin's schedules and backups show within about a minute.

`result`, when the plugin was found or installed: `{ "provider", "file", "version", "supported", "installed", "active" }` and, when `done`, `"activated"`. `installed` is whether this command installed it, `activated` whether it activated it, `active` whether it is active now, and `supported` whether SitePulse can back the site up with that version (`false` for an old copy that was already there, active or with `outdated_copy`: update it). A plugin this command installed and could not activate, or deactivated again, stays installed and inactive, so that the site's administrator can look at it, activate it or delete it (which also removes what it stored) on the Plugins screen. After the command, the site sends its inventory at its next check-in, and the check-in reports the new `backup_provider`; the activation is also a `plugin.activated` event.

| Error | Meaning |
|---|---|
| `invalid_arguments` | `provider` is not `updraftplus` or `backwpup` |
| `backup_plugin_active` | The other supported backup plugin is active |
| `site_unhealthy`, `health_check_unavailable` | A page of the site already fails (also in maintenance mode), or the site cannot load its own home page; nothing was installed (`result.problems`) |
| `no_package` | WordPress.org could not be reached, or did not offer its own package for the plugin |
| `requirements`, `unsupported_version` | The current release needs a newer PHP or WordPress, or is one SitePulse cannot use; nothing was installed |
| `outdated_copy` | An inactive copy of the plugin is there in a version SitePulse cannot use (`result.version`); nothing was activated or installed |
| `install_failed` | WordPress could not download or install the package (`result.message` says why, when WordPress does) |
| `activation_failed` | The plugin could not be activated; it is installed and inactive |
| `health_check_failed` | A page broke after the activation; the plugin was deactivated again (`result.problems`) |
| `interrupted` | The request running the command stopped before it answered |

### Backup preset format

```json
{
  "files": { "frequency": "weekly", "keep": 4, "include": ["plugins", "themes", "uploads", "other"] },
  "database": { "frequency": "daily", "keep": 14 }
}
```

`files` and `database` are optional, but a preset has at least one of them. `frequency` is `manual`, `daily`, `weekly` or `monthly` (`manual` turns the schedule off); `keep` (1–100) is how many backups the plugin keeps; `include` (files only, optional) lists the parts of the site saved: `plugins`, `themes`, `uploads` and `other` (the rest of `wp-content`). Presets never change where backups are stored or any storage credentials.

- **UpdraftPlus:** sets the files and database schedules through UpdraftPlus's own schedulers, the retention (`updraft_retain`, `updraft_retain_db`) and the included parts.
- **BackWPup:** jobs that save files get the files settings, jobs that save the database get the database settings, and a job that saves both gets the more frequent schedule and the larger retention. Retention applies to every storage of the job. When no job saves files (or the database) and its frequency is not `manual`, SitePulse creates one with the storage of the site's existing jobs (this server when there are none); with no jobs at all and the same frequency for both, it creates one job for both, as BackWPup's own setup does. Jobs run at midnight site time when their frequency changes.

### Update commands

Updates always run through WordPress's own upgrader, so packages come from WordPress.org or a premium plugin's own updater, exactly as in wp-admin; api.sitepulse.me never sends code. An update command is answered when the whole update is done or has failed, usually within minutes; the API waits up to 6 hours for the result of an update command (1 hour for other commands), and the inventory's `updates.job` shows its progress meanwhile. The plugin runs one update at a time, in WordPress cron requests:

1. **Checks.** WordPress may change files without FTP credentials (`cannot_update`), `wp-content` has at least 100 MB free (`not_enough_disk`), no other SitePulse update is running (`update_running`), and the arguments are valid (`invalid_arguments`; `backup_parts` must be `["plugins"]` for `update_plugins`, `["themes"]` for `update_themes`, and absent for `update_core`). An update whose first step could not run within 60 minutes of its receipt (WP-Cron did not run) answers `expired`, with every item `skipped`, rather than start that late.
2. **Backup first** (when `backup_first`): a full backup with the managed backup plugin, as `backup_now` makes it, or with `backup_parts` the database and those folders (`plugins` or `themes`). With UpdraftPlus, the backup is one of its "automatic backups before updates" (labelled "SitePulse (before update)" in UpdraftPlus and in the inventory's `recent` list), which does not count towards the number of backups UpdraftPlus keeps, so the site owner's own backups are not pushed out; the plugin waits for that backup itself (by its nonce), not for whatever backup finished last, and checks that UpdraftPlus's history has it with the database and the folder, else `backup_failed`. Nothing is updated when the backup fails (`backup_failed`) or takes longer than `backup_wait` minutes (`backup_timeout`). Updates do not need a backup plugin: the API queues `backup_first: false` for a site that reported no supported one, and the plugin skips the backup when none is active as the update starts (`backup_skipped` in the result).
3. **Visual check first** (a safe update's command, with `safe_update`): the plugin asks `POST /api/website/remote/safe-update` whether it may update, every 30 seconds for up to 30 minutes, until the API's visual scan before the update has finished. It asks again while the API cannot be reached. Nothing is updated when the API says to stop (`visual_check_failed`) or the wait runs out (`visual_check_timeout`).
4. **Health baseline.** The plugin loads the home page, wp-admin and, with WooCommerce, the cart and checkout pages, using WordPress's own fatal-error check (the "scrape" request the plugin editor uses). A site that already fails is not updated (`site_unhealthy`), nor a site that cannot load its own home page, because its updates could not be checked (`health_check_unavailable`, typically a host that blocks such "loopback" requests).
5. **One item at a time.** WordPress's upgrader installs the update offered for the item, with maintenance mode only while files are replaced. Then the same pages are loaded again. The update fails its health check when a page shows a PHP fatal error (in any code, such as another plugin that relied on the updated one), answers with a 5xx status it did not have before, stops answering, ends before WordPress's error check can report (where it reported before; a PHP fatal error can end a page that way), or SitePulse's error log records a fatal error in the updated plugin's, theme's or WordPress's files. A plugin or theme that fails is rolled back to its previous version (WordPress 6.3 and later keep a copy during the update) and the remaining items are skipped. WordPress core cannot be rolled back automatically. When the site administrator blocks remote management while an update runs, the items not updated yet are skipped (`blocked`). Throughout, the plugin reports how far it is (`POST /api/website/remote/command-progress`).
6. **Interrupted updates.** When the request updating an item stops before it finishes (a PHP time limit or a fatal error), WordPress still runs its shutdown actions, and SitePulse uses them first:
   - it leaves maintenance mode;
   - it restores the item from WordPress's temporary backup before WordPress deletes that backup;
   - it frees the update for its next step.

   A request that is killed outright cannot do this. Then WordPress keeps the site in maintenance mode for up to 10 minutes and refuses cron requests meanwhile. The next step afterwards removes the maintenance file (`.maintenance`) and restores the item the same way. Either way the item is reported as `interrupted`, with `rolled_back` telling whether it was restored, and the rest is skipped.

Result: `done` when every item is up to date afterwards, otherwise `failed` with the error of the first problem (`update_failed` when an item failed). `result` is `{ "backup": { "provider", "job" } | null, "items": [ { "id", "from", "to", "ok", "error", "rolled_back" } ] }`, plus `"backup_skipped": "no_backup_plugin"` when the command asked for a backup first and no supported backup plugin was active; an item that failed its health check also has `problems`, up to five short descriptions such as `https://example.com/: HTTP 500`. Item errors: `up_to_date` (no update offered; `ok` stays `true`), `not_installed`, `requirements` (the update needs a newer PHP or WordPress), `no_package` (a premium plugin without a valid license), `install_failed` (WordPress could not install it and kept the old version), `health_check_failed`, `interrupted` (the request updating it stopped, for example at a PHP time limit) and `skipped` (not tried after a failure). Items with `up_to_date`, `not_installed`, `requirements` or `no_package` do not stop the others. The plugin reports the update as an `update.completed` event with `initiator` `sitepulse` and `rolled_back` on each item.

`set_auto_updates` turns WordPress's own automatic updates on or off for installed plugins or themes (the "Enable auto-updates" links in wp-admin) and answers at once: `result` is `{ "kind", "enabled", "items" }` with the items whose setting changed.

**Command states.** `queued` → `sent` (delivered at a check-in) → `running` (started; update commands only) → `done` or `failed`; or `expired` and `cancelled`. Each command records `requested_by`, `attempts`, `started_at` and `retry_of`.

- **Redelivery:** a command that was never delivered is queued again for another 15 minutes, up to 3 attempts (`attempts`), within 45 minutes of its creation. After that, it expires, so an old request never comes back to life.
- **No answer:** a delivered command without a result expires with `no_result` after 1 hour, or 6 hours for update and recovery (`restore_backup`, `rollback_item`) commands. Such a command is never resent automatically, because the site may have run it.
- **Retry:** `commands/retry` queues a copy of a `failed`, `expired` or `cancelled` command as a new command with `retry_of` set to the original. A safe update's commands (its update, `restore_backup`, `rollback_item`) are not retried this way (409): undo it again from the safe update, or start a new one.
- **One update at a time:** a site runs one update, recovery or `install_backup_plugin` command at a time (the plugin answers `update_running` to another), so a check-in delivers at most one of them, and none while another is `sent` or `running`. Update commands waiting their turn stay `queued`, oldest first, and their 15 minutes start again at each check-in, so they wait as long as the update before them takes; they expire only when the site stops checking in. A safe update that runs or waits for a choice holds the other update and recovery commands the same way (see "Safe updates"). Other commands are delivered as usual.

A command expires 15 minutes after it is created unless it was delivered. The plugin runs up to 20 commands per check-in, in WordPress's background (cron) request. It remembers the ids of the last 50 commands so it never runs one twice, answers `expired` for a command whose `expires_at` has passed, and answers `unsupported_command` for types it does not know.

### Safe updates

A safe update updates one plugin or theme between two visual scans of the site, after a backup, so the dashboard can show what the update changed and undo it:

1. **Before.** The dashboard asks for it (`safe-updates/create`). At the same time:
   - the API scans the site's visual monitoring pages (the home page when it monitors none yet, even while its scheduled scans are off) on a comparison branch of the safe update's own. When the scan is done, the API approves each page's capture as that branch's baseline, so the branch's baselines are the site right before the update (a branch without baselines of its own is compared with the site's approved look). These scans are not part of the site's visual monitoring: its scan history, page statuses and reports leave them out;
   - the API queues the update command, with `backup_parts` (`plugins` or `themes`) and `safe_update`, so the site backs up that folder and the database while the scan runs. A site without a supported backup plugin updates without a backup.

   When the site still runs an update or recovery command it was sent earlier (`sent` or `running`), the scan waits until that command is done, so it cannot change the pages between the two scans. The scan then starts when that command's result arrives, when the site asks at step 2, or at the 15-minute check (which also expires a command the site never answered, after 6 hours). The safe update stays `preparing` meanwhile, and its own update command waits its turn as any update does.
2. **Update.** Once its backup is done, the site waits for the scan (see "Update commands", step 3), then updates as any update command does, with the health checks and the rollback of a plugin or theme that breaks a page. When the scan finished more than 30 minutes before the site is ready (a long backup), or another update was delivered to the site after the scan started, the API scans the site again first, so a change made meanwhile is not blamed on the update. The API says to stop, and nothing is updated, when remote management was turned off or blocked meanwhile (`not_active`).
3. **After.** When the update command is done, the API scans the same pages on the same branch, so each page is compared with its capture before the update.
4. **Verdict.** `passed` when no page changed by 20% or more of its pixels. Otherwise `changed`: a page changed by 20% or more, or a page that loaded before no longer does. A page the scan before could not capture is not judged: there is nothing to compare it with. The API sends the `visual_change` notification, and the dashboard shows each page before and after the update, with its differences, and offers:
   - **Keep the update** (`safe-updates/keep`);
   - **Restore** (`safe-updates/recover`): with a backup UpdraftPlus made, the API queues `restore_backup`, which restores the item's folder and the database from the backup taken before the update. Without one (no backup plugin, or BackWPup), when UpdraftPlus no longer has the backup or cannot restore it (`backup_not_found`, `restore_unsupported`), or when another update or recovery was delivered to the site since the safe update started (restoring the database would undo that too), it queues `rollback_item`, which reinstalls the version that was installed; `recovery` tells the dashboard which one it would be. Afterwards the API scans the pages once more and records how far they still are from the captures before the update (`check`). Undoing is refused (409) while another safe update of the site runs or waits for a choice, and when the update was never made.

   A page the worker could not compare for a reason of the service's own (`error_code` `vrt_failed` or `artifact_failed`: the comparison service or the image storage failed; `capture_abandoned`: the worker kept claiming the scan without finishing it) is left out of the verdict; a page that did not load (`navigation_timeout`, `capture_failed`) counts as a big change. When no page could be compared, the safe update fails with `after_check_failed`.

**Statuses:** `preparing` (the scan before and the backup run, or the scan waits for the site's earlier update) → `updating` → `checking` → `passed` or `changed` → `kept`, or `restoring` → `restored` or `restore_failed` (which may be retried); or `failed`, with `error`. Every step changes a safe update only from the status the step expects, so the site, the visual worker, the dashboard and the 15-minute check never undo each other's change; the 15-minute check also moves a safe update on when the request that brought its result or scan failed after storing it.

| Error | Meaning |
|---|---|
| `visual_check_failed` | The scan before the update failed, or its captures could not be approved; nothing was updated |
| `visual_check_timeout` | The scan before the update took more than 30 minutes; nothing was updated |
| `not_active` | Remote management was turned off or blocked before the site updated; nothing was updated |
| `update_failed`, `backup_failed`, `backup_timeout`, … | The update command's error; a plugin or theme that broke a page was rolled back |
| `update_expired`, `update_cancelled` | The update command was never run (the site never received it, or it was cancelled) |
| `update_no_result` | The site received the update command but never answered (6 hours); it may have updated, so the update can still be undone (rolled back) |
| `after_check_failed` | The scan after the update did not finish within 30 minutes, could not start or compared no page, or the site updated without waiting for the scan before it; the update stays, and can still be undone |
| `not_queued` | The update command could not be queued (also when none was queued 5 minutes after the start) |

When a safe update stops before the site received its update command, that command is cancelled, so the site does not back up for nothing. A site runs one safe update at a time: a new one is refused (409) while one runs or waits for a choice. While a safe update runs or waits for the user's choice, it holds the site's other updates and recoveries: they stay `queued` (their 15 minutes start again at each check-in) until it is done, so its scans compare only its own update, and restoring its backup never puts the database back under an update made since; the API also queues no automatic update meanwhile, skips such sites when a rollout's stage starts (`skipped` with reason `safe_update`), and holds `backup_now` and `cancel_backup` while it runs, so its own backup is neither delayed nor stopped. The hold after a big change lasts 48 hours (`hold_until`; `changed_at` is when the change was found, and the `visual_change` notification says so): afterwards the choice can still be made, but the site's other updates run again, and once one did the update can only be rolled back. A plugin or theme update that waited for a safe update which backed up the same folder (and the database) before it makes no backup of its own: the API delivers it with `backup_first: false` and `backup_reused: { "provider", "job", "safe_update" }`, the safe update's backup, as long as the safe update passed or was kept within the last 60 minutes of its update and nothing else changed the site since (other than updates that used the same backup); a safe update's own update never reuses one. A version a safe update was undone from (`restored`) is not put back by an automatic update. The API gives up on a scan that has not finished after 30 minutes and on a command that expired, in its 15-minute check.

**Recovery commands.** The plugin runs them in WordPress cron, like updates, reports them `running`, then `done` or `failed`. Both answer `invalid_arguments`, `update_running` (an update or another recovery runs), `cannot_update` (WordPress may not write files without FTP credentials), `not_enough_disk` (less than 100 MB free in `wp-content`, as for updates), `expired` (it could not start within 60 minutes of its receipt: a restore that late would take the database back without anyone expecting it) and `interrupted` (the request running it stopped before it finished, for example at a PHP time limit; it is not run again, and the next cron run answers so). After a recovery is `done`, WordPress's own automatic updates leave the undone version of that item alone (for 90 days, or until a newer version is installed), and the plugin refreshes WordPress's update offers:

- `restore_backup` (`kind`, `item`, `provider`, `job`, and `version`, the version installed before the safe update; empty when unknown) restores, through UpdraftPlus's own restorer, the item's folder and every database table from the backup whose nonce is `job`. SitePulse keeps its own settings (its settings and license, remote management state, signing key, connection, queued events, activity log, update measurements and undone versions) as they were before the restore, each loaded on every request or not as before: it puts them back as soon as UpdraftPlus has restored the options table, again at the end, and also when the request stops mid-restore. When the backup is not in UpdraftPlus's history (a database restored since forgets the backups made after it), UpdraftPlus rebuilds the history from its backup folder first. A restore does not start while an UpdraftPlus backup runs or waits to start (`backup_running` at once, or after waiting up to 30 minutes for one that started since). Only errors UpdraftPlus records during the restore fail it; its warnings do not. Errors: `backup_not_found` (UpdraftPlus no longer has that backup, or it lacks the folder or the database), `restore_unsupported` (UpdraftPlus 1.26 or later is not active), `restore_failed` (UpdraftPlus's error, or a pointer to its restore log, in `result.message`) and `restore_incomplete` (UpdraftPlus restored the backup, but the item is not back to `version`; `result.message` says which version is installed). `result` is `{ "restored": [ "plugins", "db" ] }`.
- `rollback_item` installs the version `version` of the plugin or theme from WordPress.org through WordPress's own upgrader, over the current one, in maintenance mode. Before it touches the site, it checks that WordPress.org has the package (a HEAD request). Errors: `not_installed`, `no_package` (WordPress's update check does not list the item with a WordPress.org package, as for a premium plugin; a plugin of a single file; or WordPress.org has no such version) and `install_failed` (the download or the install failed; `result` still says which version is installed). `result` is `{ "kind", "id", "from", "to" }`.

### `POST /api/website/remote/safe-update`

During a safe update, once its backup is done, the plugin asks whether it may update: `{ "command": "<the update command's id>" }`. Response: `{ "success": true, "proceed": bool, "stop": bool }`. `proceed` once the scan before the update has finished; `stop` when it failed, took more than 30 minutes, or the command is not a safe update's.

### `POST /api/website/remote/command-progress`

While it runs an update or recovery command, the plugin says how far it is whenever that changes (a new phase, the backup's progress, the next item): `{ "id": "<command id>", "progress": { "phase", "percent", "backup", "done", "total", "item" } }`, answered `{ "success": true }`. The API keeps the latest report of a delivered (`sent` or `running`) update or recovery command of the site, with the time it arrived (`progress_at`), and ignores others.

- `phase`: `backup`, `visual` (waiting for the safe update's scan before the update), `baseline`, `updating`, or for recovery commands `restoring` and `installing` (also `install_backup_plugin`).
- `percent`: how far the update itself is, 0–100: 0 while it waits for its backup or the visual check, 5 during the health baseline, then 10 plus the share of items done; `null` when the plugin cannot tell (a recovery).
- `backup`: during the `backup` phase, `{ "percent", "stage" }`: the backup plugin's own progress (UpdraftPlus's six-stage progress bar, in which an upload of the first archives while the others are still zipped (`partialclouduploading`) stays at the second stage; BackWPup's step percent; `null` when it does not say) and its stage (UpdraftPlus's job status, BackWPup's step, `queued` before it starts); otherwise `null`.
- `done` and `total` (up to 500): items updated so far, of all; `item`: the one updating now (or the one a recovery acts on).

A report that does not arrive is sent again with the next change; the command's result always says how it ended.

## Dashboard (portal) endpoints

The SitePulse dashboard calls these from trusted IPs with the existing portal authentication (`X-API-Key` and the HMAC `X-Portal-Auth` header), plus the site's `domain` and `license_key` in the body. Only dashboard users who own the license can reach a site; the license alone never creates commands. Every endpoint that changes something takes `requested_by`, the email of the dashboard user acting, which the site's roles must allow (see "Roles"). A signed request that changes something is accepted once: the same `X-Portal-Auth` again (a replay within its five minutes) gets `409` with "This request was already received.".

| Endpoint | Body | Purpose |
|---|---|---|
| `POST /api/portal/remote-management` | — | Status: switch, `active`, last check-in, what the site reported (`site`, with `wp_admin`, see "wp-admin reachability"), backup warnings, `cron` (see "WP-Cron") |
| `POST /api/portal/remote-management/update` | `enabled`, `requested_by` | Turn remote management off; turning it on takes the site's connection key (see "Connecting a site to an account"), so `enabled: true` answers 422 while it is off |
| `POST /api/portal/remote-management/inventory` | — | Latest software and backup inventory, backup warnings |
| `POST /api/portal/remote-management/backup-provider` | `backup_provider` (`updraftplus`, `backwpup` or `null`), `requested_by` | Pick the backup plugin to manage when both are active |
| `POST /api/portal/remote-management/update-policy` | — | The site's update policy (defaults until it is changed) |
| `POST /api/portal/remote-management/update-policy/save` | `policy` (the update policy format), `requested_by` | Change the site's update policy |
| `POST /api/portal/remote-management/events` | `limit` (≤ 100), `before` (event time) | Event history, newest first |
| `POST /api/portal/remote-management/commands` | `limit` (≤ 100) | Recent commands and their results, with `progress` and `progress_at` as the site last reported them (see `command-progress`), and `held_by` (`{ "id", "name", "status" }` of the safe update a queued update or recovery waits for, or `null`) |
| `POST /api/portal/remote-management/commands/create` | `type`, `args`, `requested_by` | Queue a command (requires `active`); `apply_backup_preset` takes `args.preset_id`, a preset owned by `requested_by` |
| `POST /api/portal/remote-management/commands/cancel` | `id`, `requested_by` | Cancel a command that was not delivered yet |
| `POST /api/portal/remote-management/commands/retry` | `id`, `requested_by` | Queue a copy of a `failed`, `expired` or `cancelled` command (requires `active`) |
| `POST /api/portal/remote-management/timeline` | `limit` (≤ 100, default 50), `before` (time), `categories` (optional list) | The site's activity timeline, newest first |
| `POST /api/portal/remote-management/reports` | — | The site's stored monthly reports |
| `POST /api/portal/remote-management/reports/generate` | `month` (`YYYY-MM`), `requested_by` | Build (or rebuild) a month's report and return it |
| `POST /api/portal/remote-management/reports/download` | `month` | A link to the report as a PDF, valid for 24 hours |
| `POST /api/portal/remote-management/reports/send` | `month`, `requested_by` | Email the report to the site's report recipients now |
| `POST /api/portal/remote-management/notifications` | — | Notification settings and the 20 latest notifications |
| `POST /api/portal/remote-management/notifications/save` | `notifications` (the settings format), `rotate_webhook_secret` (optional), `requested_by` | Change the notification settings |
| `POST /api/portal/remote-management/notifications/test` | `requested_by` | Send a test message to every configured channel |
| `POST /api/portal/remote-management/updates/overview` | `sites` (1–100 `{ "domain", "license_key" }`) | The updates each site offers, see "Updates across sites" |
| `POST /api/portal/remote-management/updates/queue` | `sites`, `requested_by`, `plugins` (files), `themes` (stylesheets), `core` (boolean) | Queue the chosen updates on every site that offers them, see "Updates across sites" |
| `POST /api/portal/remote-management/safe-updates` | `limit` (≤ 50, default 10) | The site's safe updates, newest first: a list of safe update objects (see below) |
| `POST /api/portal/remote-management/safe-updates/create` | `kind` (`plugin` or `theme`), `item` (file or stylesheet), `requested_by` | Start a safe update (see "Safe updates"); 409 with a message when the site is not active, its SitePulse plugin does not run safe updates yet (no `safe_update` in its check-in `features`), WordPress cannot update files on the site by itself (`can_update` false), it runs one already or has one waiting for a choice, offers no installable update for the item, or an update of the item is already queued or running |
| `POST /api/portal/remote-management/safe-updates/show` | `id` | A safe update with `pages`: each page of its scan after the update, the big changes first, with `result_id`, `url`, `status`, `diff_percent`, `big`, `error`, `images` (`before`, `after`, `diff`: public URLs, `null` when missing or expired) and `has_images` (`before`, `after`, `diff`: whether the image exists, for the private-image route) |
| `POST /api/portal/remote-management/safe-updates/keep` | `id`, `requested_by` | Keep the update after a big change (409 when it is not waiting for a choice, also when another decision came first) |
| `POST /api/portal/remote-management/safe-updates/recover` | `id`, `requested_by` | Restore the backup taken before the update, or roll it back (`recovery` says which); 409 when it cannot be undone now, or another safe update of the site holds it |
| `POST /api/portal/remote-management/safe-updates/waiting` | `sites` (1–100 `{ "domain", "license_key" }`, instead of `domain` and `license_key`) | Safe updates of those sites waiting for a choice after a big change, and those running now: `{ "safe_updates": [ { "domain", … } ], "running": [ { "domain", … } ], "unknown_sites": [...] }` |
| `POST /api/portal/remote-management/activity` | `sites`, `limit` (≤ 100, default 50), `before` (time), `categories` (optional list) | The activity of all these sites in one list, newest first, see "Updates across sites" |
| `POST /api/portal/remote-management/alerts` | `sites` (1–100 `{ "domain", "license_key" }`, instead of `domain` and `license_key`), `after` (the id of the last alert read), `limit` (≤ 200, default 100) | Alerts of those sites after `after`, oldest first: `{ "alerts": [ { "id", "domain", "trigger", "subject", "message", "data", "created_at" } ], "unknown_sites": [...] }` |
| `POST /api/portal/remote-management/roles` | — | Who may view or manage the site |
| `POST /api/portal/remote-management/roles/save` | `roles`, `requested_by` | Change the site's roles |
| `POST /api/portal/remote-management/rotate-key` | `requested_by` | Give the site a new signing key (see "Key rotation") |

Backup presets belong to a dashboard user (their email) instead of a site, so these endpoints take `email` instead of `domain` and `license_key`:

| Endpoint | Body | Purpose |
|---|---|---|
| `POST /api/portal/remote-management/presets` | `email` | The user's presets, by name |
| `POST /api/portal/remote-management/presets/save` | `email`, `id` (to change one), `name` (unique per user), `settings` (the preset format) | Create or change a preset |
| `POST /api/portal/remote-management/presets/delete` | `email`, `id` | Delete a preset; commands already queued keep their copy |

Rollouts also belong to a dashboard user and span several sites, each named with its `domain` and `license_key`:

| Endpoint | Body | Purpose |
|---|---|---|
| `POST /api/portal/remote-management/rollouts` | `email` | The user's rollouts, newest first (up to 50) |
| `POST /api/portal/remote-management/rollouts/create` | `email`, `type`, `args`, `sites` (2–100 `{ "domain", "license_key" }`), `canary` (default 2), `wait_minutes` (0–1440, default 0) | Start a rollout |
| `POST /api/portal/remote-management/rollouts/show` | `email`, `id` | A rollout with each site's command and status |
| `POST /api/portal/remote-management/rollouts/cancel` | `email`, `id` | Stop a rollout and cancel its commands that were not delivered yet |

### Roles

A site has no roles until the dashboard saves some; until then, every dashboard user who reaches the site may manage it. Once saved, `roles` is a list of `{ "email", "role" }`:

| Role | May |
|---|---|
| `viewer` | Read only (no endpoint that takes `requested_by`) |
| `manager` | Everything that changes the site except roles and the signing key: the switch, backup plugin, update policy, commands and retries, reports, notifications, rollouts |
| `admin` | Everything, including `roles/save` and `rotate-key` |

- **Refusals:** a `requested_by` without the role an endpoint needs gets 403 `not_allowed`.
- **Saving roles:** `roles/save` must keep at least one `admin`. Once roles exist, only an `admin` may change them. The first save must list `requested_by` as an `admin`, so nobody locks themselves out.
- **Commands:** they keep `requested_by`, as before.

### Key rotation

`rotate-key` (admin) gives the site a new random signing key, for example when a backup holding the site's license may have leaked. The license itself does not change: free license keys are derived from the site and checked that way by every SitePulse service, and Pro keys belong to the license account. A leaked license no longer works against remote management, and it cannot undo the rotation: the API replaces a rotated key only for a request that proves it comes from the site's own domain, and then by a key made from that proof, never by the license (see "Registering again without the license").

1. The API keeps the new key as pending. The site goes on signing with its current key (the license, or an earlier rotated key), which stays valid.
2. At the next check-in the API sends `new_key`, and the site confirms it with `POST /api/website/remote/key`, signed with the new key.
3. On that confirmation the API makes the new key the site's signing key. The old one keeps working for 7 days, only so that a site that never received the confirmation can recover. At its next check-in the API offers the new key again, and the confirmation succeeds.

Rotating again before the site confirmed replaces the pending key. The timeline shows a `key.rotated` entry in the `key` category, with `requested_by`.

### Rollouts

A rollout queues the same command on several sites, a few at a time:

1. **Canary:** the command is queued on the first `canary` sites (1 to one less than the number of sites).
2. **Wait:** when every canary command is `done`, the rollout waits `wait_minutes`. As soon as a canary command fails, expires or is cancelled, or when every canary site was skipped, the rollout stops (`halted`) and the other sites are not touched; canary commands already queued are left as they are.
3. **The rest:** the command is queued on every other site. The rollout is `completed` when all of them have finished, whatever their results.

- **Statuses:** `canary`, `waiting`, `rolling_out`, `completed`, `halted`, `cancelled`.
- **Sites:** each site is `pending`, `queued`, `done`, `failed`, `skipped` (with `reason`: `not_active`, `not_allowed`, `no_backup_plugin` for a backup command, or `safe_update` for an update or recovery command while a safe update holds the site, checked when its stage starts) or `cancelled`, and carries its `command` id.
- **Commands:** `type` and `args` are those of `commands/create`, except `cancel_backup` and `apply_backup_preset`.
- **Progress:** the API advances a rollout when a command result arrives and every 15 minutes.
- **Retention:** finished rollouts are kept 90 days.

### Updates across sites

The dashboard shows what all of a user's sites can update, and updates chosen items on all of them at once. These endpoints take `sites` like `alerts`: up to 100 `{ "domain", "license_key" }`, each answered once, with the ones that do not match listed in `unknown_sites`.

`updates/overview` answers `{ "sites": [...], "unknown_sites": [...] }`. Each site:

```json
{
  "domain": "shop.example", "active": true, "enabled": true, "blocked": false, "last_check_in_at": "2026-10-16T14:43:03+00:00",
  "backup": {
    "provider": "updraftplus", "last": { "time": "2026-10-16T02:00:00Z", "ok": true }, "next": "2026-10-17T02:00:00Z", "running": null,
    "schedules": [ { "name": "Files", "contents": ["files"], "frequency": "weekly", "keep": 4, "destinations": ["googledrive"] } ],
    "warnings": [ { "code": "overdue", "message": "…" } ]
  },
  "can_update": true, "reason": null, "safe_update": true, "collected_at": "2026-10-16T02:56:19+00:00",
  "plugins": [ { "id": "elementor/elementor.php", "name": "Elementor", "from": "3.30.1", "to": "3.31.0", "installable": true, "security": false, "excluded": false } ],
  "themes": [ { "id": "astra", "name": "Astra", "from": "4.11.0", "to": "4.11.1", "installable": true, "security": false, "excluded": false } ],
  "core": { "id": "wordpress", "name": "WordPress", "from": "7.1.2", "to": "7.1.3", "installable": true, "security": false, "excluded": false },
  "pending": { "plugins": [ "woocommerce/woocommerce.php" ], "themes": [], "core": false },
  "progress": { "type": "update_plugins", "phase": "backup", "percent": 0, "backup": { "percent": 40, "stage": "filescreating" }, "done": 0, "total": 1, "item": null }
}
```

`enabled` is whether the dashboard turned remote management on, `blocked` whether the site's administrator blocked it, and `active` whether it works now (the site has also checked in). `backup` is the managed backup plugin (`provider` is `null` without one: the site can be updated but not backed up) and what the inventory says about backups: the `last` one (`null` until one is reported), the `next` scheduled one, the one `running` now (`{ "name", "stage" }` or `null`) and the `schedules`, with the site's `warnings` (see "Backup warnings"). It lists every update in the site's last inventory, whatever its update policy. `installable` is `false` for an update without a download package or that needs a newer PHP or WordPress than the site has; `security` says it fixes a vulnerability SitePulse found in the installed version; `excluded` that the site's update policy excludes it (see "Update policy"). `core` is the newest WordPress release offered and newer than the installed one, or `null`. `safe_update` is whether the site's plugin runs safe updates (`features` at check-in). `pending` holds what update commands that are `queued`, `sent` or `running` already install. `progress` is how far the running one is, as the site last reported it (see `command-progress`), with its `type`; `null` when none runs or it has not reported yet.

`updates/queue` queues, on each site, the chosen items it offers and can install, leaving out the ones already `pending` and the ones its update policy excludes, and answers `{ "sites": [ { "domain", "status", "reason", "commands", "items" } ], "unknown_sites": [...] }`. `status` is `queued` (with the new command ids and the number of items) or `skipped` with `reason`: `not_active`, `not_allowed` (the user's role on the site is below manager), `no_inventory`, `cannot_update` (`can_update` is `false`), `already_updating` (what it offers of the choice is already `pending`), `excluded` (its update policy excludes the rest) or `nothing_to_update`. A site gets one `update_plugins` command per 50 plugins, one `update_themes` command and one `update_core` command for the newest release, with the site's `backup_wait`; only its first command backs up first (when its policy says so and the site has a supported backup plugin), since the commands run one after the other (see "One update at a time"). At least one item or `core` must be chosen.

`updates/overview` also gives each site's `cron` (see "WP-Cron") and `wp_admin` (see "wp-admin reachability").

A safe update answers `{ "id", "kind", "item", "name", "from", "to", "status", "error", "requested_by", "backup": { "provider", "job" } | null, "recovery": "restore_backup" | "rollback_item" | null, "threshold_percent": 20, "pages_changed", "max_diff_percent", "check": { "status", "pages_changed", "max_diff_percent" } | null, "decided_by", "decided_at", "changed_at", "hold_until", "created_at", "finished_at", "progress" }`. `changed_at` is when a big change was found and `hold_until` until when it holds the site's other updates (48 hours later); both `null` otherwise.

`progress` says how far each step is, for progress bars: `before`, `after` and `check` are the scans (`{ "status", "done", "total", "percent" }`: pages scanned so far, as the visual worker reports them; `null` before the scan exists, except `before` while it waits for the site's earlier update: `{ "status": "pending", "done": 0, "total": 0, "percent": 0, "waiting_for": "update" }`); `backup` is `{ "status": "waiting" | "running" | "done" | "skipped" | "failed", "percent", "stage" }` from the update command's reports (`skipped` without a backup plugin); `update` and `undo` are the update and recovery commands (`{ "status": "waiting" | "running" | "done" | "failed", "phase", "percent", "item" }`; the update waits while its backup and the scan before it run; `null` without such a command).

`activity` answers `{ "activity": [ { "domain", "time", "category", "type", "summary", "data" } ], "unknown_sites": [...] }`: the entries of each site's timeline (see "Timeline", same `limit`, `before` and `categories`) merged, newest first, each with its site's `domain`.

### wp-admin reachability

The plugin checks, from the site's own server, that wp-admin can be reached: it requests `/wp-admin/` and `wp-login.php` the way WordPress checks an edited plugin for fatal errors (a loopback request with WordPress's own fatal-error markers), every hour in WP-Cron, at a check-in when the last check is older than 15 minutes, and when an administrator asks for it (Check now) on the plugin's pages, which show the result; the admin bar shows it too. The result goes with the check-in as `wp_admin`:

- `reachable`: `true` when `/wp-admin/` answered (a 2xx, or a redirect to the login page, as it does for a visitor) and `wp-login.php` answered 200, and neither reported a PHP fatal error;
- `status` and `login_status`: the HTTP status of `/wp-admin/` and of `wp-login.php` (`0` when the request got no answer);
- `ms`: how long both requests took, in milliseconds;
- `error`: `null`, or why it is not reachable: `timeout`, `connection_failed` (the server could not connect to itself: DNS, a firewall, or loopback requests blocked), `http_<status>` (such as `http_503`), `fatal_error` (a PHP fatal error on the page), with `message` (up to 200 characters: the fatal error's first line, or the transport's own message) when there is one;
- `checked_at`: when the check ran (UTC).

The API keeps the last report per site (`site.wp_admin` in the status, `wp_admin` per site in `updates/overview`; `null` from a plugin that does not check), and while `reachable` is `false` the site's update warnings carry `wp_admin_unreachable`: the health checks around updates load wp-admin, so an update would stop with `health_check_unavailable`. The dashboard shows the result on the site's card and marks the site in its lists while wp-admin cannot be reached.

### WP-Cron

The plugin checks in, runs commands, takes each update step and resumes backups in WP-Cron, which WordPress runs only when the site gets visitors, unless a server cron job runs it (often with `DISABLE_WP_CRON`). A quiet site would therefore pick up commands late and stop between update steps. Requesting a site's `wp-cron.php` runs its due tasks even with `DISABLE_WP_CRON`, so every minute the API wakes:

- sites with a command `queued`, `sent` or `running`, so a command starts within about a minute and every update step and backup resumption follows;
- sites whose last check-in is older than twice their check-in interval (10 minutes).

Only active sites (remote management on, not blocked on the site, and checked in at least once) are woken: a site with a command at most once a minute, a late site at most once per check-in interval (so a site that is gone costs a request every 5 minutes), 50 at a time, with an 8-second timeout and no redirects. A site is also woken, with `sitepulse_check_in=1`, as soon as it is set up with its connection key (see "Connecting a site to an account"). The request carries no `doing_wp_cron` (WordPress runs nothing when that value does not match the lock it set itself). For a site with a command still `queued` it adds `sitepulse_check_in=1`: the plugin then moves its next check-in to that cron run, so the command is delivered at once, unless a wake made it check in less than a minute ago (anyone can request that address, so the flag does nothing else). The API requests the `cron.url` the site reported when its host is the site's domain (with or without `www.`) and its path ends in `/wp-cron.php` with no query, and `https://<domain>/wp-cron.php` otherwise, so a site cannot point the API at another server or page. It resolves the host itself, refuses ports other than 80 and 443 (`blocked_port`), hosts that do not resolve (`unresolved`) and any address that is not public, such as private, loopback, link-local or reserved ones (`blocked_host`), then connects to the address it checked, so a changed DNS answer cannot send the request elsewhere; it reads at most 64 KB of the answer. A development API (`REMOTE_MANAGEMENT_WAKE_PRIVATE_HOSTS=true`) may wake private addresses and other ports. The wake runs in the API's scheduler every minute: a run starts requests for up to 20 seconds and at most 2,000 sites, the sites with a command first, then the longest silent, and the next run goes on with the sites left.

The status and `updates/overview` give each site's `cron`:

```json
{ "disabled": false, "late": 40, "wake": { "at": "2026-10-16T17:02:00Z", "ok": true, "status": 200, "error": null }, "warning": null }
```

`disabled` and `late` are from the last check-in (`null` before plugin 1.5); `wake` is the last wake (`error`: `unreachable`, `http_<status>`, `blocked_port`, `unresolved` or `blocked_host`). `warning` is `unreachable` when the last wake failed and the site has not checked in since (the site cannot be woken, so it waits for visitors), `not_running` when a task had waited an hour or more at the last check-in (WP-Cron does not run by itself, so scheduled backups run late), or `null`. Both are fixed with a server cron job that requests `wp-cron.php` every 5 minutes. Meanwhile, when its check-in is 10 minutes late, the plugin checks in at the end of a wp-admin page an administrator opens, after the page is sent.

### Backup warnings

The API checks the latest inventory whenever the dashboard reads the status or the inventory, and returns `backup_warnings`, a list of `{ "code", "message" }`:

| Code | When |
|---|---|
| `local_only` | Every scheduled backup (or, with none scheduled, every schedule) stores its archives only on this server (no storage for UpdraftPlus, only `folder` for BackWPup). |
| `no_backup` | A backup is scheduled but there is no successful backup yet. |
| `overdue` | The last successful backup is older than twice the most frequent schedule. |
| `small_backup` | The newest backup is less than half the size of the previous backup with the same contents. |

### Update policy

Each site has an update policy; until the dashboard changes it, it is this default:

```json
{
  "automatic": true,
  "plugins": "minor",
  "themes": "minor",
  "core": "minor",
  "exclude": [],
  "wait_days": 3,
  "window": { "start": 1, "end": 5 },
  "backup_first": true,
  "backup_wait": 60
}
```

`plugins` and `themes` are `none`, `security`, `minor` or `all`; `core` is `none`, `minor` or `all`:

- `security`: only updates that fix a vulnerability of the installed version, as SitePulse's Wordfence scan of the site lists it (`patched_versions`).
- `minor`: security updates and updates within the same major version (the first number for plugins and themes, such as 3.30.1 → 3.31.0; the same branch for WordPress, such as 7.1.2 → 7.1.3).
- `all`: every update.

`exclude` lists plugin files and theme stylesheets that are never updated automatically or by updates across sites (`updates/queue`), such as `woocommerce/woocommerce.php`; the dashboard can still update them on the site's own page (`commands/create`). `wait_days` (0–30) holds an update until that many days after SitePulse first saw it offered on any site, so quick fix releases arrive first; security updates do not wait. Offers count only from sites whose remote management is active, at most 500 per inventory, and an offer no site has reported for 90 days is forgotten. `window` is the hours of the day, in the site's time zone, in which automatic updates may start (`start` 0–23, `end` 1–24; a window such as 22–4 wraps past midnight). `backup_first` and `backup_wait` apply to automatic updates; a site without a supported backup plugin is updated without a backup. `automatic: false` turns automatic updates off; the dashboard can still queue updates.

**Automatic updates.** While remote management is active, at each check-in in the site's window the API queues at most one automatic update command (`requested_by` is `automatic`): plugins first, then themes, then WordPress, each with the security updates first. It skips items that are excluded, have no download package, need a newer PHP or WordPress than the site has, failed in an update command during the last 24 hours, or whose offered version a safe update was undone from. It queues nothing while another update command is queued or running, before the inventory has been refreshed after the last update, or after an automatic update failed in the last 24 hours. WordPress minor releases are left to WordPress when its own automatic updates install them (`core.auto_update` `minor` or `major`).

**Visual check.** After an update command succeeds, the API starts a visual scan of the site (trigger `update`) when visual monitoring is on for it, and records the scan's id as `visual_scan` in the command's result.

### Update warnings

The status and inventory responses also return `update_warnings` and `security_updates`:

| Code | When |
|---|---|
| `cannot_update` | WordPress cannot update files on its own (`updates.reason`). |
| `other_manager` | Other tools also update or manage the site (`updates.management_tools`), so updates may be done twice or undone. |
| `security_updates` | Updates fix known vulnerabilities of installed plugins, themes or WordPress. |

`security_updates` lists those updates: `{ "kind", "id", "version" }`.

### Slowdowns and security fixes

The API marks:

- **Update slowdowns:** a measured `update.impact` whose `after.ms` is at least 50 ms and 20% above `before.ms`.
- **Site slowdowns:** a `performance.daily` with at least 50 page loads whose `ms` is at least 50 ms and 25% above the median of the site's previous 7 daily figures (it needs 3 earlier days).
- **Security fixes:** an `update.completed` item that fixes a vulnerability of the version it replaced, as the site's Wordfence scan lists it when the event arrives.

### Timeline

`POST /api/portal/remote-management/timeline` answers `{ "success": true, "timeline": [ { "time", "category", "type", "summary", "data" } ] }`, newest first. `summary` is one English sentence such as "Elementor 3.31.0 made pages 120 ms slower (182 → 302 ms per page load)."; `data` holds the details. For the next page, pass the oldest `time` as `before`; entries at exactly that time are not repeated.

| Category | Types | Comes from |
|---|---|---|
| `update` | `update.completed` (items carry `security`) | events |
| `performance` | `update.impact` (carries `slowdown`), `performance.daily` (carries `slowdown` and `median_ms`) | events |
| `backup` | `backup.completed`, `backup_provider.changed` | events |
| `plugin` | `plugin.activated`, `plugin.deactivated` | events |
| `theme` | `theme.switched` | events |
| `error` | `error.fatal` | events |
| `key` | `key.rotated` (with `requested_by`) | key rotations |
| `command` | `command.queued` (with `requested_by`), `command.started`, `command.finished` (with `status`, `error`, and `visual_scan`: `{ "status", "pages_total", "pages_changed" }` when one ran) | commands |
| `notification` | `notification.sent` (with `trigger`, `status`, `channels`) | notifications |

### Monthly reports

A report summarizes one month of a site for its client, in the site's time zone (UTC when it is not known):

```json
{
  "month": "2026-10",
  "timezone": "Europe/Madrid",
  "generated_at": "2026-11-01T12:00:04Z",
  "site": { "domain": "example.com", "name": "Example" },
  "updates": {
    "applied": [{ "kind": "plugin", "id": "elementor/elementor.php", "name": "Elementor", "from": "3.30.1", "to": "3.31.0", "time": "2026-10-16T01:10:00Z", "initiator": "sitepulse", "security": true }],
    "failed": [{ "kind": "plugin", "id": "forms/forms.php", "name": "Forms", "from": "2.0", "to": "2.0", "time": "2026-10-16T01:12:00Z", "rolled_back": true }],
    "security_fixes": 1
  },
  "backups": { "succeeded": 30, "failed": 1, "last_success": "2026-10-31T02:00:00Z", "largest": 55000000 },
  "performance": {
    "impacts": [{ "kind": "plugin", "id": "elementor/elementor.php", "name": "Elementor", "to": "3.31.0", "before_ms": 182.4, "after_ms": 302.9, "slowdown": true }],
    "average_ms": 410.2, "days": 31, "slowdowns": 1
  },
  "errors": { "count": 4, "top": [{ "message": "Uncaught Error: …", "source": { "kind": "plugin", "id": "forms" }, "count": 3 }] },
  "visual_checks": { "count": 3, "with_changes": 1 },
  "pending": { "updates": 2, "security_updates": 0 }
}
```

- `pending` is read from the latest inventory when the report is built.
- Uptime is not part of the report until SitePulse measures it.
- On the first of each month at 12:00 UTC, when the previous month is over in every time zone, the API builds that month's report for every site with remote management switched on. When the site has report recipients, it emails them the PDF.
- `updates.failed` lists items that did not update or were rolled back (`rolled_back`); the commands' results hold the reasons.
- `reports` answers `{ "reports": [ { "month", "generated_at", "sent_at" } ], "buildable_months": [...] }`; `reports/send` answers `{ "sent_to": 2 }`, or 422 when the site has no report recipients. Each recipient gets a message of their own. A site's reports can be emailed 3 times a day; after that `reports/send` answers 429 with a `message`.
- `reports/generate` accepts the current month and the two previous ones (events are kept 90 days) and replaces the stored copy.
- `reports/download` and `reports/send` use the stored copy, building it first when there is none.
- Stored reports are kept 13 months.
- The PDF link expires after 24 hours, like the performance report's.

### Notifications

Each site has its notification settings. Until the dashboard saves them, there are no channels and nothing is sent, but every alert whose trigger is on is still **recorded** (status `recorded`). The SitePulse dashboard reads recorded alerts with `alerts` and sends them through its own Slack connection:

```json
{
  "emails": ["ops@agency.example"],
  "slack_webhook_url": "https://hooks.slack.com/services/T000/B000/XXXX",
  "webhook_url": "https://hooks.agency.example/sitepulse",
  "triggers": ["update_failed", "backup_failed", "backup_overdue", "check_ins_stopped", "fatal_error", "update_slowdown", "site_slowdown"],
  "report_emails": ["client@example.com"]
}
```

- **Fields:** `emails` and `report_emails` hold up to 10 addresses each. `slack_webhook_url` must be a Slack incoming webhook (`https://hooks.slack.com/…`). `webhook_url` must be HTTPS on a public host, with no user name or password; the API checks the host's addresses when the settings are saved and again before each delivery.
- **Webhook secret:** the settings response includes `webhook_secret`. It is created when a webhook URL is first saved, and `rotate_webhook_secret: true` replaces it.
- **`triggers`:** by default, every trigger is on.

| Trigger | When | Sent |
|---|---|---|
| `update_failed` | An update command (`update_plugins`, `update_themes`, `update_core`) finishes `failed`, including rolled-back updates, or undoing a safe update failed (`restore_backup`, `rollback_item`) | Once per command |
| `backup_failed` | A `backup.completed` event with `ok: false`, or a `backup_now` command that failed | Once per event or command |
| `backup_overdue` | The `overdue` or `no_backup` backup warning appears | Once until the warning clears |
| `check_ins_stopped` | An active site has not checked in for 2 hours: the site may be down, or WP-Cron is not running | Once, plus a second message when check-ins resume, whose `data` has `"resolved": true` |
| `fatal_error` | `error.fatal` events arrive | At most once an hour per site, summarizing them |
| `update_slowdown` | An update slowdown | Once per measurement |
| `site_slowdown` | A site slowdown | Once per day |
| `visual_change` | A safe update changed a page by 20% or more, or a page no longer loads (see "Safe updates"); `data` holds `safe_update`, `kind`, `item`, `from`, `to` and the changed `pages` | Once per safe update |

The API checks `backup_overdue` and `check_ins_stopped` every 15 minutes, only for sites with remote management switched on. Deliveries are queued and tried up to 3 times per channel.

- **Email:** plain text, from the API's mail sender.
- **Slack:** a message with the subject and text.
- **Webhook:** `POST` JSON `{ "id", "trigger", "site": { "domain", "name" }, "subject", "message", "data", "occurred_at" }` with these headers:
  - `X-SitePulse-Event` (the trigger) and `X-SitePulse-Timestamp` (Unix seconds);
  - `X-SitePulse-Signature`: `sha256=` followed by the hexadecimal HMAC-SHA256 of `<timestamp>.<body>`, keyed with `webhook_secret`.

  Redirects are not followed, the timeout is 10 seconds, and any 2xx status counts as delivered.

The notifications log keeps `id`, `trigger`, `subject`, `message`, `status` (`pending`, `sent`, `partial`, `failed`, or `recorded` without channels), `channels` (each channel's `pending`, `sent` or `failed`), `created_at` and `sent_at`. `notifications`, and `notifications/save`, answer `{ "settings", "triggers", "recent" }`, where `recent` holds the 20 latest log entries. `notifications/test` sends a `test` notification right away and returns its log entry, or 422 when the site has no channel; a site gets 5 test notifications a day, then 429 with a `message`.

**Limits.** The alerts a site's own events raise (`backup_failed` from `backup.completed`, `update_slowdown`, `site_slowdown`) are recorded at most 10 times per site an hour. An alert's `data` keeps the fields its trigger documents, with strings cut to 500 characters and lists to 50 entries, and is `{ "truncated": true }` past 64 KB; `message` is cut to 4,000 characters. Email goes to each address in a message of its own.

## Retention

The API keeps events, finished commands, notifications, finished rollouts and finished safe updates for 90 days, monthly reports for 13 months (their PDF links expire after 24 hours), and only the latest inventory per site. The plugin keeps up to 200 undelivered events (the oldest are dropped first), the last 100 remote-management activity entries and up to 50 pending update measurements; it sends events only while remote management is active, up to 50 per request. Uninstalling the plugin deletes all of them.

## Development

`scripts/remote-api-mock.php`, in the plugin repository, is a small stand-in for the API for local development. Run it with `SITEPULSE_MOCK_LICENSE=<the site's license> php -S 127.0.0.1:8099 scripts/remote-api-mock.php`, and define `SITEPULSE_REMOTE_API_BASE` as `http://127.0.0.1:8099` in the site's `wp-config.php`.

- **The site endpoints:** it checks and signs requests as the API does, and answers check-ins as active every minute.
- **Commands:** `GET /mock/queue?type=…&args=<JSON>` queues one. Like the API, it delivers one update command at a time: the next waits until the site reports the previous one `done` or `failed`.
- **Key rotation:** `GET /mock/rotate?key=…` offers a new signing key at the next check-in.
- **State:** `GET /mock/state` shows what the site sent (check-ins, inventory, events, command results). It is kept in a JSON file, `SITEPULSE_MOCK_STATE`, which defaults to the system's temporary folder.

It is not shipped with the plugin.

## Phases

1. **Read-only and switches:** signed endpoints, dashboard switch, backup provider detection, local block switch, activity log, inventory, events, `refresh_inventory`.
2. **Backups:** `backup_now`, `cancel_backup`, backup presets, warnings for backups kept only on the same server, unusually small backups and overdue backups.
3. **Updates:** `update_plugins`, `update_themes`, `update_core` and `set_auto_updates`; update policies (security and minor updates automatic, major updates manual, 3-day wait, 1–5 am window) with automatic updates; pre-checks, a backup first, one update at a time with health checks and rollback; a visual check after updates; warnings about security updates and other management tools.
4. **Extras:** performance impact of each update, daily performance and fatal errors, site activity timeline, monthly client reports, failure notifications by email, Slack and webhook.
5. **Safe updates:** a plugin or theme updated between two visual scans after a backup of that folder and the database, the `visual_change` notification, and restoring that backup (UpdraftPlus) or rolling the item back.
6. **Installing a backup plugin:** `install_backup_plugin` for a site without one: UpdraftPlus or BackWPup from WordPress.org, activated and checked.
