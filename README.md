<div align="center">
  <img src="panel/assets/postcoral-logo.svg" alt="Postcoral Logo" width="84" height="84" />
  <h1>Postcoral</h1>
  <p><strong>Modern, Self-Hosted Enterprise Mail Server &amp; White-Label Control Panel</strong></p>

  <p>
    <a href="https://postcoral.com"><img src="https://img.shields.io/badge/Website-postcoral.com-4ADE80?style=flat-square&logoColor=052E16" alt="Website"></a>
    <a href="LICENSE"><img src="https://img.shields.io/badge/License-AGPL--3.0-22C55E?style=flat-square" alt="License: AGPL-3.0"></a>
    <img src="https://img.shields.io/badge/OS-Ubuntu%20%7C%20Debian%20%7C%20AlmaLinux%20%7C%20Rocky%20%7C%20CentOS-181A1D?style=flat-square" alt="Supported OS">
    <img src="https://img.shields.io/badge/Stack-Mail%20Engine%20%7C%20PowerDNS%20%7C%20Roundcube%20%7C%20PostgreSQL-181A1D?style=flat-square" alt="Stack">
  </p>
</div>

---

**Postcoral** is a complete, lightweight, self-hosted email infrastructure suite with a modern dark-charcoal & light-green web control panel. It integrates a high-performance Mail Engine, **PowerDNS Authoritative 5.2**, **Roundcube Webmail**, automated **Let's Encrypt SSL + Custom PEM upload**, **1-Click Backup & Restore**, **Domain Admin RBAC**, and **White-Label Branding** (change logo, app name, and accent color straight from the Admin UI).

## Supported Operating Systems
* **Ubuntu** 22.04 LTS / 24.04 LTS
* **Debian** 11 (Bullseye) / 12 (Bookworm)
* **AlmaLinux / Rocky Linux / CentOS Stream** 8 & 9

## Prerequisites
Point these two DNS `A` records to your VPS IP address before installing, and ensure ports `25, 53 (TCP/UDP), 80, 443, 465, 587, 143, 993, 4190` are open:
* `mail.yourdomain.com` → `YOUR_VPS_IP`
* `webmail.yourdomain.com` → `YOUR_VPS_IP`

---

## Quick Installation

### Option A: One-Command Install (Direct from GitHub)
```bash
curl -fsSL https://raw.githubusercontent.com/postcoral/postcoral/main/get-postcoral.sh | sudo bash
```

### Option B: Direct Two-Command Install (GitHub Tarball)
```bash
curl -fsSL https://github.com/postcoral/postcoral/archive/refs/heads/main.tar.gz | tar -xz && cd postcoral-main
chmod +x install.sh scripts/*.sh && sudo bash install.sh
```

---

## Final Post-Install Step (Sync Mail Engine Password)
After `install.sh` completes, link the auto-generated Mail Engine password to the Postcoral Control Panel:

```bash
# 1. Print initial bootstrap password from Mail Engine logs
/opt/postcoral/postcoral-ctl.sh engine-pass

# 2. Save it to /opt/postcoral/panel/.env.php
/opt/postcoral/postcoral-ctl.sh set-engine-pass "PASTE_ENGINE_PASSWORD_HERE"
```

Sign in at **`https://mail.yourdomain.com/login.php`** using username `admin` and the SuperAdmin password saved in `/opt/postcoral/CREDENTIALS.txt`.

---

## Key Features
* **Multi-Domain Mail Management:** Unlimited domains, mailboxes, storage quotas, forwarding aliases, and distribution lists.
* **Built-in PowerDNS 5.2:** Full authoritative DNS zone editor (`A`, `AAAA`, `CNAME`, `MX`, `TXT`, `SRV`, `CAA`, `TLSA`) with RFC 2136 TSIG dynamic updates for automatic DKIM/SPF/DMARC publishing.
* **Dual-Layer SSL/TLS:** Automated Let's Encrypt issuance (Certbot + ACME) plus an OpenSSL-validated **Custom PEM Certificate Uploader** for Mail SNI and Nginx HTTPS.
* **Roundcube Elastic Webmail:** Pre-configured with IMAP/993, SMTP/587, and ManageSieve/4190 inbox filters.
* **1-Click Full-Stack Backup & Restore:** Daily 03:00 UTC Zstd snapshots covering PostgreSQL (`mailcore`, `pdns`, `roundcube`, `panel`), mail blobs, branding uploads, and SSL certificates.
* **White-Label Branding:** Upload your own PNG/SVG/WebP logo, rename the application, and customize the accent color directly from the **Branding & Logo** panel.
* **Role-Based Access Control (RBAC):** Create **Domain Admins** restricted strictly to their assigned domains.

---

## Architecture

| Container / Service | Internal IP | Role |
| :--- | :--- | :--- |
| `postcoral-mta` | `172.30.0.30` | SMTP (`25/465/587`), IMAP (`143/993`), JMAP, ManageSieve (`4190`), Antispam, Auto DKIM |
| `postcoral-pdns` | `172.30.0.20` | PowerDNS Authoritative (`53 TCP/UDP`), REST API (`8081`), RFC 2136 TSIG |
| `postcoral-roundcube` | `172.30.0.40` | Roundcube Webmail (Elastic Theme + ManageSieve) |
| `postcoral-db` | `172.30.0.10` | PostgreSQL 16 (isolated databases for Mail Engine, PowerDNS, Roundcube & Panel) |
| Nginx + PHP-FPM | Host (`80/443`) | TLS reverse proxy & Postcoral Control Panel |

---

## Maintenance CLI (`/opt/postcoral/postcoral-ctl.sh`)
```bash
/opt/postcoral/postcoral-ctl.sh status                        # Check all containers & Nginx
/opt/postcoral/postcoral-ctl.sh reset-admin-pass "NewPass!"   # Reset Panel SuperAdmin password
/opt/postcoral/backup.sh                                      # Run immediate full backup
/opt/postcoral/restore.sh /opt/postcoral/backups/full/<ARCHIVE>.tar
```

---

## Hosting the Official Website (`website/` → `postcoral.com`)
The `website/` folder contains the complete static product website ready for `https://postcoral.com`:
1. Upload the contents of `website/` (`index.html`, `get-postcoral.sh`, `assets/postcoral-logo.svg`, `robots.txt`) to your `postcoral.com` web root (or point `postcoral.com` DNS to GitHub Pages).
2. Both `https://postcoral.com` and `https://postcoral.com/get-postcoral.sh` work immediately with zero configuration, pulling the latest release directly from `https://github.com/postcoral/postcoral`.

---

## License
Licensed under the **GNU Affero General Public License v3.0 (AGPL-3.0)**. See the `LICENSE` file for full details.
