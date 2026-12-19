-- Run after the schema and upgrade files (safe to repeat)
GRANT ALL PRIVILEGES ON ALL TABLES IN SCHEMA public TO postcoral;
GRANT ALL PRIVILEGES ON ALL SEQUENCES IN SCHEMA public TO postcoral;
DO $$
BEGIN
  IF EXISTS (SELECT FROM pg_roles WHERE rolname = 'sogo') THEN
    GRANT USAGE ON SCHEMA public TO sogo;
    GRANT SELECT ON sogo_users TO sogo;
    GRANT UPDATE (c_password) ON sogo_users TO sogo;
  END IF;
END
$$;
