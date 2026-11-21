#!/usr/bin/env bash
# Staging PostgreSQL backup (custom format) with 14-day retention. Runs as the postgres OS user.
set -euo pipefail
DB="${OMR_DB:-one_more_rep_staging}"
DIR="${OMR_BACKUP_DIR:-/var/backups/one-more-rep}"
mkdir -p "$DIR"; chmod 700 "$DIR"
FILE="$DIR/${DB}_$(date +%Y%m%d_%H%M%S).dump"
pg_dump --format=custom --no-owner --file="$FILE" "$DB"
sha256sum "$FILE" > "$FILE.sha256"
find "$DIR" -name "${DB}_*.dump*" -mtime +14 -delete
echo "Backup written: $FILE"
# Restore drill (to a scratch database, never over staging):
#   createdb omr_restore_test && pg_restore --no-owner -d omr_restore_test "$FILE"
