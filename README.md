<div align="center">
  <img src="panel/assets/postcoral-logo.svg" alt="Postcoral Logo" width="84" height="84" />
  <h1>Postcoral</h1>
  <p><strong>Native, Zero-Docker Self-Hosted Mail Server &amp; White-Label Control Panel</strong></p>

  <p>
    <a href="https://postcoral.com"><img src="https://img.shields.io/badge/Website-postcoral.com-4ADE80?style=flat-square&logoColor=052E16" alt="Website"></a>
    <a href="LICENSE"><img src="https://img.shields.io/badge/License-AGPL--3.0-22C55E?style=flat-square" alt="License: AGPL-3.0"></a>
    <img src="https://img.shields.io/badge/Docker-Not%20Required-4ADE80?style=flat-square" alt="No Docker">
    <img src="https://img.shields.io/badge/OS-Ubuntu%20%7C%20Debian%20%7C%20AlmaLinux%20%7C%20Rocky%20%7C%20CentOS-181A1D?style=flat-square" alt="Supported OS">
  </p>
</div>

---

**Postcoral** is a lightweight, 100% **native Linux** mail server suite (Mail-in-a-Box style — **no Docker required**). It deploys **Postfix**, **Dovecot**, **OpenDKIM**, **PowerDNS Authoritative**, **Roundcube Webmail**, **PostgreSQL**, **Fail2Ban**, and **Nginx + Let's Encrypt SSL** managed natively by `systemd`, controlled through a modern dark-charcoal & light-green web panel with custom logo branding.

## Supported Operating Systems
* **Ubuntu** 22.04 LTS / 24.04 LTS
* **Debian** 11 (Bullseye) / 12 (Bookworm)
* **AlmaLinux / Rocky Linux / CentOS Stream** 8 & 9

## Prerequisites
Point these two DNS `A` records to your VPS IP before installing (DNS Only / not proxied), and open ports `25, 53 (TCP/UDP), 80, 443, 465, 587, 143, 993, 4190`:
* `mail.yourdomain.com` → `YOUR_VPS_IP`
* `webmail.yourdomain.com` → `YOUR_VPS_IP`

---

## Quick Installation (No Docker, Zero Post-Install Sync Needed)

### Option A: One-Command Install (Direct from GitHub)
```bash
curl -fsSL https://raw.githubusercontent.com/postcoral/postcoral-repo/v2/get-postcoral.sh | sudo bash -s v2
```

### Option B: Two-Command Direct Tarball Install
```bash
curl -fsSL https://github.com/postcoral/postcoral-repo/v2/archive/refs/heads/main.tar.gz | tar -xz && cd postcoral-repo-main
chmod +x install.sh scripts/*.sh && sudo bash install.sh
```

Once `install.sh` completes, sign in immediately at **`https://mail.yourdomain.com/login.php`** with username `admin` and the SuperAdmin password printed in `/opt/postcoral/CREDENTIALS.txt`.

---

## Native Architecture (7 `systemd` Services)

| Service | Ports | Role |
| :--- | :--- | :--- |
| `postfix` | `25, 465, 587` | SMTP delivery & submission backed by PostgreSQL virtual domains/mailboxes/aliases |
| `dovecot` | `143, 993, 4190` | IMAP/IMAPS, LMTP delivery, SASL auth, Maildir quotas & ManageSieve filters |
| `opendkim` | `127.0.0.1:8891` | 2048-bit RSA DKIM signing & verification milter |
| `pdns` | `53 TCP/UDP` | PowerDNS Authoritative Server + local REST API (`127.0.0.1:8081`) |
| `postgresql` | `127.0.0.1:5432` | Unified PostgreSQL databases (`postcoral`, `pdns`, `roundcube`) |
| `nginx` + `php-fpm` | `80, 443` | TLS reverse proxy serving Postcoral Control Panel & Roundcube Webmail 1.6.22 |
| `fail2ban` | Host | Automated brute-force IP banning for Postfix & Dovecot |

---

## CLI Helper (`postcoral-ctl`)
```bash
postcoral-ctl status                         # Check all 7 native services
postcoral-ctl reset-admin-pass "NewPass!"    # Reset SuperAdmin password
postcoral-ctl dkim example.com               # Generate/rotate OpenDKIM key
postcoral-ctl backup                         # Run full-stack native backup
```

---

## License
Licensed under the **GNU Affero General Public License v3.0 (AGPL-3.0)**.
