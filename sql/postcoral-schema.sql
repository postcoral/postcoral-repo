-- Postcoral Unified Native Mail & Control Panel Schema (PostgreSQL)

CREATE TABLE IF NOT EXISTS mail_domains (
    id SERIAL PRIMARY KEY,
    name VARCHAR(255) UNIQUE NOT NULL,
    description VARCHAR(255) DEFAULT '',
    dkim_selector VARCHAR(64) NOT NULL DEFAULT 'mail',
    active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW(),
    CONSTRAINT chk_domain_lower CHECK (name = LOWER(name))
);

CREATE TABLE IF NOT EXISTS mail_users (
    id SERIAL PRIMARY KEY,
    domain_id INTEGER NOT NULL REFERENCES mail_domains(id) ON DELETE CASCADE,
    email VARCHAR(255) UNIQUE NOT NULL,
    password_hash TEXT NOT NULL,
    full_name VARCHAR(190) DEFAULT '',
    quota_mb INTEGER NOT NULL DEFAULT 2048,
    active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW(),
    CONSTRAINT chk_email_lower CHECK (email = LOWER(email))
);

CREATE INDEX IF NOT EXISTS idx_mail_users_domain ON mail_users (domain_id);

CREATE TABLE IF NOT EXISTS mail_aliases (
    id SERIAL PRIMARY KEY,
    domain_id INTEGER NOT NULL REFERENCES mail_domains(id) ON DELETE CASCADE,
    source VARCHAR(255) NOT NULL,
    destination TEXT NOT NULL,
    active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW(),
    CONSTRAINT chk_alias_source_lower CHECK (source = LOWER(source)),
    UNIQUE (source, destination)
);

CREATE INDEX IF NOT EXISTS idx_mail_aliases_source ON mail_aliases (source);

CREATE TABLE IF NOT EXISTS panel_users (
    id SERIAL PRIMARY KEY,
    username VARCHAR(64) UNIQUE NOT NULL,
    email VARCHAR(190) UNIQUE NOT NULL,
    password_hash TEXT NOT NULL,
    role VARCHAR(20) NOT NULL CHECK (role IN ('superadmin', 'reseller', 'user', 'domainadmin')),
    active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW(),
    last_login TIMESTAMP WITH TIME ZONE
);

CREATE TABLE IF NOT EXISTS panel_domain_admins (
    user_id INTEGER NOT NULL REFERENCES panel_users(id) ON DELETE CASCADE,
    domain VARCHAR(255) NOT NULL,
    PRIMARY KEY (user_id, domain)
);

CREATE TABLE IF NOT EXISTS panel_settings (
    key VARCHAR(64) PRIMARY KEY,
    value TEXT NOT NULL DEFAULT '',
    updated_at TIMESTAMP WITH TIME ZONE DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS panel_antispam_rules (
    id SERIAL PRIMARY KEY,
    domain VARCHAR(255) NOT NULL,
    rule_type VARCHAR(16) NOT NULL CHECK (rule_type IN ('allow', 'block')),
    entry VARCHAR(255) NOT NULL,
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS panel_audit_logs (
    id SERIAL PRIMARY KEY,
    username VARCHAR(64) NOT NULL,
    action VARCHAR(64) NOT NULL,
    target VARCHAR(255) DEFAULT '',
    details TEXT DEFAULT '',
    ip_address VARCHAR(64) DEFAULT '',
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_audit_created ON panel_audit_logs (created_at DESC);

INSERT INTO panel_settings (key, value) VALUES
  ('app_name', 'Postcoral'),
  ('app_tagline', 'Enterprise Mail Suite'),
  ('accent_color', '#4ADE80'),
  ('logo_type', 'default'),
  ('logo_value', '')
ON CONFLICT (key) DO NOTHING;
