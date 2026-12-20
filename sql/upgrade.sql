-- Postcoral 2.0 upgrade. Safe to run many times.
ALTER TABLE panel_users ADD COLUMN IF NOT EXISTS totp_secret     TEXT    NOT NULL DEFAULT '';
ALTER TABLE panel_users ADD COLUMN IF NOT EXISTS totp_enabled    BOOLEAN NOT NULL DEFAULT FALSE;
ALTER TABLE panel_users ADD COLUMN IF NOT EXISTS totp_backup     TEXT    NOT NULL DEFAULT '[]';
ALTER TABLE panel_users ADD COLUMN IF NOT EXISTS totp_last_step  BIGINT  NOT NULL DEFAULT 0;
ALTER TABLE panel_users ADD COLUMN IF NOT EXISTS session_version INTEGER NOT NULL DEFAULT 1;
ALTER TABLE mail_users  ADD COLUMN IF NOT EXISTS app_only        BOOLEAN NOT NULL DEFAULT FALSE;

CREATE TABLE IF NOT EXISTS mail_app_passwords (
    id SERIAL PRIMARY KEY,
    email VARCHAR(255) NOT NULL REFERENCES mail_users(email) ON DELETE CASCADE,
    label VARCHAR(80) NOT NULL,
    password_hash TEXT NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_app_pw_email ON mail_app_passwords (email, id);

CREATE TABLE IF NOT EXISTS panel_login_attempts (
    id SERIAL PRIMARY KEY,
    username VARCHAR(190) NOT NULL,
    ip VARCHAR(64) NOT NULL,
    result VARCHAR(16) NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_attempts ON panel_login_attempts (ip, created_at DESC);

CREATE TABLE IF NOT EXISTS panel_trusted_devices (
    token_hash CHAR(64) PRIMARY KEY,
    user_id INTEGER NOT NULL REFERENCES panel_users(id) ON DELETE CASCADE,
    expires_at TIMESTAMPTZ NOT NULL
);

CREATE TABLE IF NOT EXISTS panel_autoreplies (
    id SERIAL PRIMARY KEY,
    scope VARCHAR(8) NOT NULL CHECK (scope IN ('domain','mailbox')),
    target VARCHAR(255) NOT NULL,
    enabled BOOLEAN NOT NULL DEFAULT TRUE,
    subject VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    start_date DATE,
    end_date DATE,
    office_only BOOLEAN NOT NULL DEFAULT FALSE,
    work_days VARCHAR(16) NOT NULL DEFAULT '1,2,3,4,5',
    work_start SMALLINT NOT NULL DEFAULT 9,
    work_end SMALLINT NOT NULL DEFAULT 18,
    UNIQUE (scope, target)
);

CREATE TABLE IF NOT EXISTS panel_api_keys (
    id SERIAL PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    prefix VARCHAR(16) NOT NULL,
    key_hash CHAR(64) UNIQUE NOT NULL,
    scopes VARCHAR(120) NOT NULL,
    mailboxes TEXT NOT NULL DEFAULT '',
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    last_used TIMESTAMPTZ
);

CREATE TABLE IF NOT EXISTS panel_webhooks (
    id SERIAL PRIMARY KEY,
    platform VARCHAR(20) NOT NULL,
    url TEXT NOT NULL,
    events TEXT NOT NULL,
    watch TEXT NOT NULL DEFAULT '',
    secret VARCHAR(64) NOT NULL,
    last_status VARCHAR(80) NOT NULL DEFAULT '',
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS panel_events (
    id SERIAL PRIMARY KEY,
    webhook_id INTEGER NOT NULL REFERENCES panel_webhooks(id) ON DELETE CASCADE,
    event VARCHAR(40) NOT NULL,
    payload TEXT NOT NULL,
    tries SMALLINT NOT NULL DEFAULT 0,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS panel_seen_mail (
    mailbox VARCHAR(255) NOT NULL,
    msg_id VARCHAR(190) NOT NULL,
    seen_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    PRIMARY KEY (mailbox, msg_id)
);

CREATE TABLE IF NOT EXISTS panel_outbox (
    id SERIAL PRIMARY KEY,
    mailbox VARCHAR(255) NOT NULL,
    recipient VARCHAR(255) NOT NULL,
    subject VARCHAR(255) NOT NULL,
    body TEXT NOT NULL,
    status VARCHAR(10) NOT NULL DEFAULT 'pending',
    created_by VARCHAR(80) NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS panel_migrations (
    id SERIAL PRIMARY KEY,
    mailbox VARCHAR(255) NOT NULL,
    host VARCHAR(190) NOT NULL,
    port INTEGER NOT NULL,
    security VARCHAR(10) NOT NULL,
    remote_user VARCHAR(255) NOT NULL,
    secret TEXT NOT NULL DEFAULT '',
    status VARCHAR(10) NOT NULL DEFAULT 'queued',
    log TEXT NOT NULL DEFAULT '',
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    finished_at TIMESTAMPTZ
);

-- Hosting accounts: Admin > Reseller > User, with packages and limits
CREATE TABLE IF NOT EXISTS panel_packages (
    id SERIAL PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    kind VARCHAR(8) NOT NULL DEFAULT 'user' CHECK (kind IN ('user','reseller')),
    owner_id INTEGER REFERENCES panel_users(id) ON DELETE CASCADE,
    max_users INTEGER,
    max_domains INTEGER,
    max_mailboxes INTEGER,
    max_aliases INTEGER,
    storage_mb BIGINT,
    send_per_day INTEGER,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
ALTER TABLE panel_users  ADD COLUMN IF NOT EXISTS package_id INTEGER REFERENCES panel_packages(id);
ALTER TABLE panel_users  ADD COLUMN IF NOT EXISTS parent_id  INTEGER REFERENCES panel_users(id) ON DELETE SET NULL;
ALTER TABLE mail_domains ADD COLUMN IF NOT EXISTS owner_id   INTEGER REFERENCES panel_users(id) ON DELETE SET NULL;
ALTER TABLE mail_domains ADD COLUMN IF NOT EXISTS suspended  BOOLEAN NOT NULL DEFAULT FALSE;
ALTER TABLE mail_domains ADD COLUMN IF NOT EXISTS manual_suspend BOOLEAN NOT NULL DEFAULT FALSE;

ALTER TABLE panel_users DROP CONSTRAINT IF EXISTS panel_users_role_check;
UPDATE panel_users SET role = 'user' WHERE role = 'domainadmin';
ALTER TABLE panel_users ADD CONSTRAINT panel_users_role_check CHECK (role IN ('superadmin','reseller','user'));

-- Old "domain admins" become the owners of their domains
UPDATE mail_domains d SET owner_id = (
    SELECT a.user_id FROM panel_domain_admins a JOIN panel_users u ON u.id = a.user_id
    WHERE a.domain = d.name AND u.role = 'user' ORDER BY a.user_id LIMIT 1)
WHERE d.owner_id IS NULL AND NOT EXISTS (SELECT 1 FROM panel_settings WHERE key = 'schema_hosting');
INSERT INTO panel_settings (key, value) VALUES ('schema_hosting', '1') ON CONFLICT (key) DO NOTHING;

-- Recipients sent today, per account (used for the daily sending limit)
CREATE TABLE IF NOT EXISTS panel_send_counts (
    account_id INTEGER NOT NULL REFERENCES panel_users(id) ON DELETE CASCADE,
    day DATE NOT NULL,
    sent INTEGER NOT NULL DEFAULT 0,
    PRIMARY KEY (account_id, day)
);

-- Login source for the SOGo webmail
CREATE OR REPLACE VIEW sogo_users AS
SELECT email AS c_uid,
       email AS c_name,
       password_hash AS c_password,
       COALESCE(NULLIF(full_name, ''), email)::varchar AS c_cn,
       email AS mail
FROM mail_users
WHERE active = TRUE
  AND NOT EXISTS (SELECT 1 FROM mail_domains d WHERE d.id = mail_users.domain_id AND d.suspended);

-- One-time move from the old green defaults to the coral design
DO $$
BEGIN
  IF NOT EXISTS (SELECT 1 FROM panel_settings WHERE key = 'schema_version') THEN
    UPDATE panel_settings SET value = '' WHERE key = 'accent_color' AND UPPER(value) = '#4ADE80';
    UPDATE panel_settings SET value = 'Native Mail Suite' WHERE key = 'app_tagline' AND value = 'Enterprise Mail Suite';
    INSERT INTO panel_settings (key, value) VALUES ('schema_version', '2');
  END IF;
END $$;

-- Domain DNS verification: a domain must have working MX/SPF/DKIM/DMARC
-- records before mailboxes can be created on it.
ALTER TABLE mail_domains ADD COLUMN IF NOT EXISTS verified_at TIMESTAMP WITH TIME ZONE;
-- Grandfather in every domain that already has mail flowing, so existing
-- installs are never locked out of a domain that already works.
UPDATE mail_domains SET verified_at = NOW()
WHERE verified_at IS NULL AND EXISTS (SELECT 1 FROM mail_users WHERE mail_users.domain_id = mail_domains.id);

-- IP management: sending IPs (IPv4 and IPv6), assignable as shared (pooled,
-- the default) or dedicated to one user/reseller, used for SPF and outbound
-- sending. The server's own detected IPs are seeded in automatically.
CREATE TABLE IF NOT EXISTS mail_ips (
    id SERIAL PRIMARY KEY,
    address VARCHAR(64) NOT NULL UNIQUE,
    version SMALLINT NOT NULL CHECK (version IN (4, 6)),
    kind VARCHAR(10) NOT NULL DEFAULT 'shared' CHECK (kind IN ('shared', 'dedicated')),
    owner_id INTEGER REFERENCES panel_users(id) ON DELETE SET NULL,
    active BOOLEAN NOT NULL DEFAULT TRUE,
    auto_detected BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_mail_ips_owner ON mail_ips (owner_id) WHERE owner_id IS NOT NULL;
