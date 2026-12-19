#!/usr/bin/env bash
# Rebuilds the auto reply rules and the sending limit from the database.
set -euo pipefail
exec /usr/bin/php /opt/postcoral/cli/sync-mail.php
