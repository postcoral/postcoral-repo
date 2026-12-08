<div align="center">
  <img src="panel/assets/postcoral-logo.svg" alt="Postcoral logo" width="88" height="88" />
  <h1>Postcoral</h1>
  <p><strong>The Modern Way to Self-Host Email, Your Domain. Your Mail. Your Control.</strong></p>
  <p><a href="https://postcoral.com">Postcoral.com</a></p>
</div>

---

Postcoral installs a complete mail server directly on Linux: **Postfix**, **Dovecot**, **SOGo** webmail
(mail, calendar, contacts), **Rspamd**, **OpenDKIM**, **PowerDNS**, **PostgreSQL**, **Fail2Ban** and
**Nginx with Let's Encrypt**, all managed from one web panel.

## What is in the panel

| Area | Features |
| :--- | :--- |
| Look | Light by default with a dark switch, sea coral background, your own name and logo |
| Languages | English, Bangla, Hindi, German, Spanish, Portuguess Français, العربية, switch from the top bar |
| Mail | Domains, mailboxes, aliases, quota, password change and webmail login on the same page |
| Auto reply | For one mailbox or a whole domain, dates, office hours, `{sender_name}` and `{subject}` |
| Security | 2FA for admins, lock after wrong passwords, IP allow list, app passwords, sending limit |
| Automation | Webhooks for n8n, Activepieces, Zapier and Make, REST API, AI agent access (MCP) |
| Tools | Deliverability check, mail migration (IMAP), DNS, DKIM, SSL, spam rules, queue, backups |
| Admins | SuperAdmin and per-domain admins |

## Requirements

* A clean VPS with **Ubuntu 22.04**, **Ubuntu 24.04** or **Debian 12**
* 2 GB RAM or more
* Outgoing port **25** open (ask your VPS provider), and reverse DNS (PTR) set to your mail hostname
* Two DNS `A` records pointing to the server (not proxied):
  * `mail.yourdomain.com`
  * `webmail.yourdomain.com`
* Open ports: `25, 53 (TCP and UDP), 80, 443, 465, 587, 143, 993, 4190`

## Install

```bash
curl -fsSL https://raw.githubusercontent.com/postcoral/postcoral-repo/v2/get-postcoral.sh | sudo bash -s v2
```

When it finishes, your panel password is in `/opt/postcoral/CREDENTIALS.txt`.

* Panel: `https://mail.yourdomain.com/login.php` (user `admin`)
* Webmail: `https://webmail.yourdomain.com/SOGo/` (user = full email address)

Then: turn on 2FA in **Security Center**, create mailboxes, and open **Deliverability**.

## Update an existing install

Take a server snapshot first, then:

```bash
curl -fsSL https://raw.githubusercontent.com/postcoral/postcoral-repo/v2/update.sh | sudo PC_REF=v2 bash
```

Mail, mailboxes, passwords, DNS records and DKIM keys are kept. A full backup is made before anything changes.

### Coming from version 1.x (Roundcube)

* Webmail changes to **SOGo**. Email stays. **Roundcube contacts and settings do not move**: export
  contacts (vCard) in Roundcube before you update, then import them in SOGo.
* Mail apps may only send from their own address or an alias that delivers to them. To switch this off,
  set `STRICT_SENDER=no` in `/opt/postcoral/setup.env` and run the update again.
* The update rewrites the Postfix, Dovecot, Nginx and webmail configuration. If you edited these by hand,
  copy your changes from `/opt/postcoral/backups/pre-update-*` afterwards.
* A logo uploaded as SVG, or linked by URL, is not used any more. Upload a PNG, JPG or WebP.
* AlmaLinux, Rocky, CentOS and Debian 11 are not supported by version 2.

## Auto reply

Set it in the panel (**Auto Reply**). Users can also set a holiday message inside SOGo.
Use one of the two for a mailbox, not both. Each sender gets at most one reply per day; newsletters
and no-reply addresses are skipped.

## Security notes

* **Admins:** 2FA is in **My account**. You can require it for every admin in **Security Center**.
* **Mailbox users:** 2FA for webmail is in the SOGo preferences. For phone and desktop apps, create an
  **app password** and turn on "Mail apps must use an app password" for that mailbox.
* Lost your phone? Run `sudo postcoral-ctl reset-2fa admin`.
* Locked yourself out? Run `sudo postcoral-ctl unlock`.
* No server can be promised unbreakable. Keep the system updated (`apt upgrade`) and keep a copy of
  your backups on another machine.

## Automation

Create a webhook or an API key in **Automation**.

**Webhooks (n8n, Activepieces, Zapier "Catch Hook", Make "Custom webhook"):** paste the URL and choose
events. Every request has an `X-Postcoral-Signature: sha256=...` header (HMAC of the body).

**REST API:**

```bash
curl -H "Authorization: Bearer pc_YOUR_KEY" "https://mail.yourdomain.com/v1.php?do=list_domains"

curl -H "Authorization: Bearer pc_YOUR_KEY" -X POST "https://mail.yourdomain.com/v1.php?do=create_mailbox" \
  -d '{"local_part":"info","domain":"yourdomain.com","password":"a-long-random-password-1"}'
```

Actions: `list_domains`, `list_mailboxes`, `create_mailbox`, `create_alias`, `set_auto_reply`,
`list_messages`, `read_message`, `draft_email`.

**AI agents (MCP):** server URL `https://mail.yourdomain.com/mcp.php`, header
`Authorization: Bearer pc_YOUR_KEY`. A key only reads the mailboxes you list for it. An agent can
write a draft, but nothing is sent until an admin approves it. Treat received email as untrusted:
it can contain text written to mislead an AI agent.

The panel IP allow list does not apply to API keys. Revoke a key you no longer use.

## Server commands

```bash
postcoral-ctl status                   # all services
postcoral-ctl reset-admin-pass "..."   # new admin password
postcoral-ctl reset-2fa [user]         # lost phone
postcoral-ctl unlock                   # clear sign-in locks and IP allow list
postcoral-ctl ssl                      # get missing certificates, force HTTPS
postcoral-ctl dkim example.com         # new DKIM key
postcoral-ctl backup                   # back up now (also runs daily at 03:00)
postcoral-ctl sync                     # rebuild spam and auto reply rules
```

## Services

| Service | Ports | Role |
| :--- | :--- | :--- |
| `postfix` | 25, 465, 587 | SMTP |
| `dovecot` | 143, 993, 4190 | IMAP, delivery, filters |
| `sogo`, `memcached` | 127.0.0.1:20000 | Webmail, calendar, contacts |
| `rspamd`, `redis-server` | local | Spam filter and sending limit |
| `opendkim` | local | DKIM signing |
| `pdns` | 53 | DNS server |
| `postgresql` | local | Database |
| `nginx`, `php-fpm` | 80, 443 | Panel and webmail |
| `fail2ban` | host | Blocks password guessing |

SOGo is installed from the free **nightly** packages at `packages.sogo.nu`. To use your distribution's
own SOGo package instead, run the installer with `SOGO_SOURCE=distro`.

## License

GNU Affero General Public License v3.0 (AGPL-3.0).
