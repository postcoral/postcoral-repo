CREATE TABLE IF NOT EXISTS panel_users (
    id SERIAL PRIMARY KEY,
    username VARCHAR(64) UNIQUE NOT NULL,
    email VARCHAR(190) UNIQUE NOT NULL,
    password_hash TEXT NOT NULL,
    role VARCHAR(20) NOT NULL CHECK (role IN ('superadmin', 'domainadmin')),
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
  ('logo_value', ''),
  ('spam_mark_score', '5.0'),
  ('spam_reject_score', '12.0')
ON CONFLICT (key) DO NOTHING;
