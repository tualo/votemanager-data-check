#!/usr/bin/env bash
set -euo pipefail

database='disposable2'
count="${1:-10}"

if [[ ! "$count" =~ ^[1-9][0-9]*$ ]] || (( ${#count} > 3 )) || (( count > 500 )); then
    printf 'Usage: %s [1-500]\n' "$0" >&2
    exit 2
fi

mariadb_bin="${MARIADB_BIN:-mariadb}"
if ! command -v "$mariadb_bin" >/dev/null 2>&1; then
    printf 'MariaDB-Client nicht gefunden: %s\n' "$mariadb_bin" >&2
    exit 1
fi
if ! command -v openssl >/dev/null 2>&1; then
    printf 'openssl wird zum Erzeugen eindeutiger Testkennungen benötigt.\n' >&2
    exit 1
fi
if ! command -v python3 >/dev/null 2>&1; then
    printf 'Python 3 wird zum Erzeugen zufälliger Testpasswörter benötigt.\n' >&2
    exit 1
fi
if ! command -v htpasswd >/dev/null 2>&1; then
    printf 'htpasswd mit bcrypt-Unterstützung wird zum Erzeugen der bcrypt-Hashes benötigt.\n' >&2
    exit 1
fi

defaults_file="${MARIADB_DEFAULTS_FILE:-}"
if [[ -n "$defaults_file" ]]; then
    if [[ ! -r "$defaults_file" ]]; then
        printf 'MariaDB-Konfigurationsdatei nicht lesbar: %s\n' "$defaults_file" >&2
        exit 1
    fi
fi

connection_args=(--database="$database" --default-character-set=utf8mb4 --host="${MARIADB_HOST:-127.0.0.1}")
[[ -n "${MARIADB_PORT:-}" ]] && connection_args+=(--port="$MARIADB_PORT")
[[ -n "${MARIADB_USER:-}" ]] && connection_args+=(--user="$MARIADB_USER")

run_sql() {
    if [[ -n "$defaults_file" ]]; then
        "$mariadb_bin" --defaults-extra-file="$defaults_file" "${connection_args[@]}" \
            --batch --skip-column-names "$@"
    else
        "$mariadb_bin" "${connection_args[@]}" --batch --skip-column-names "$@"
    fi
}

required_columns=$(run_sql -e "
    SELECT COUNT(DISTINCT CONCAT(TABLE_NAME, '.', COLUMN_NAME))
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND (
        (TABLE_NAME = 'vm_nace_codes' AND COLUMN_NAME = 'code')
        OR         (TABLE_NAME = 'vm_company_data' AND COLUMN_NAME IN ('id', 'nace_code', 'is_test', 'wahlgruppe', 'wahlbezirk', 'firma_1', 'firma_2', 'firma_3', 'firma_4'))
        OR (TABLE_NAME = 'vm_access_codes' AND COLUMN_NAME IN ('id', 'company_id', 'pwgen_user', 'pwgen_id', 'pwgen_hash'))
        OR (TABLE_NAME = 'stimmzettel' AND COLUMN_NAME IN ('wahlgruppe', 'wahlbezirk'))
      );")
if [[ "$required_columns" != '17' ]]; then
    printf 'Das Schema von %s entspricht nicht der erwarteten DDL (NACE code, company id/nace_code/is_test/wahlgruppe/wahlbezirk/firma_1..firma_4, access id/company_id/pwgen_* und stimmzettel wahlgruppe/wahlbezirk).\n' "$database" >&2
    exit 1
fi

generator_count=$(run_sql -e "
    SELECT COUNT(*)
    FROM information_schema.ROUTINES
    WHERE ROUTINE_SCHEMA = DATABASE()
      AND ROUTINE_NAME = 'setPWGenRandom'
      AND ROUTINE_TYPE = 'PROCEDURE';")
precalc_columns=$(run_sql -e "
    SELECT COUNT(DISTINCT COLUMN_NAME)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'pwgen_precalc'
      AND COLUMN_NAME IN ('random', 'name', 'length', 'used');")
if [[ "$generator_count" != '1' || "$precalc_columns" != '4' ]]; then
    printf 'Die Prozedur setPWGenRandom oder die benötigte Tabelle pwgen_precalc fehlt bzw. hat ein inkompatibles Schema.\n' >&2
    exit 1
fi

nace_count=$(run_sql -e 'SELECT COUNT(*) FROM vm_nace_codes;')
if [[ ! "$nace_count" =~ ^[0-9]+$ ]] || (( nace_count == 0 )); then
    printf 'vm_nace_codes in %s enthält keine NACE-Codes. Bitte zuerst den Katalog importieren.\n' "$database" >&2
    exit 1
fi

ballot_combination_count=$(run_sql -e "
    SELECT COUNT(*)
    FROM (
        SELECT wahlgruppe, wahlbezirk
        FROM stimmzettel
        WHERE wahlgruppe IS NOT NULL AND wahlbezirk IS NOT NULL
        GROUP BY wahlgruppe, wahlbezirk
    ) AS ballot_combinations;")
if [[ ! "$ballot_combination_count" =~ ^[0-9]+$ ]] || (( ballot_combination_count == 0 )); then
    printf 'stimmzettel in %s enthält keine vollständigen Wahlgruppe/Wahlbezirk-Kombinationen.\n' "$database" >&2
    exit 1
fi

pending_access_codes=$(run_sql -e "
    SELECT COUNT(*)
    FROM vm_access_codes
    WHERE pwgen_id IS NULL OR pwgen_id = ''
       OR pwgen_user IS NULL OR pwgen_user = '';")
if [[ ! "$pending_access_codes" =~ ^[0-9]+$ ]] || (( pending_access_codes != 0 )); then
    printf 'vm_access_codes enthält bereits unvollständige pwgen_id/pwgen_user-Werte. Die Prozeduren würden auch diese Zeilen ändern; bitte zuerst bereinigen.\n' >&2
    exit 1
fi

available_ids=$(run_sql -e "
    SELECT COUNT(*)
    FROM pwgen_precalc
    WHERE name = 'userid8' AND length = 8 AND used = 0;")
available_usernames=$(run_sql -e "
    SELECT COUNT(*)
    FROM pwgen_precalc
    WHERE name = 'username8' AND length = 8 AND used = 0;")
if [[ ! "$available_ids" =~ ^[0-9]+$ || ! "$available_usernames" =~ ^[0-9]+$ ]] \
    || (( available_ids < count || available_usernames < count )); then
    printf 'pwgen_precalc enthält nicht genügend unbenutzte Werte für %s Testdatensätze (userid8: %s, username8: %s).\n' \
        "$count" "$available_ids" "$available_usernames" >&2
    exit 1
fi

umask 077
sql_file=$(mktemp "${TMPDIR:-/tmp}/vm-test-data.XXXXXX")
seed_started=0
cleanup() {
    local status=$?
    trap - EXIT
    rm -f "$sql_file"
    if (( status != 0 && seed_started )); then
        printf 'Seed fehlgeschlagen; bereinige die angelegten Testzeilen.\n' >&2
        if ! run_sql -e "
            START TRANSACTION;
            UPDATE pwgen_precalc p
            JOIN vm_access_codes a
              ON (p.name = 'userid8' AND p.length = 8 AND p.random = a.pwgen_id)
              OR (p.name = 'username8' AND p.length = 8 AND p.random = a.pwgen_user)
            SET p.used = 0
            WHERE a.company_id LIKE '${prefix}-%' AND p.used = 1;
            DELETE FROM vm_access_codes WHERE company_id LIKE '${prefix}-%';
            DELETE FROM vm_company_data WHERE id LIKE '${prefix}-%';
            COMMIT;"; then
            printf 'Automatische Bereinigung fehlgeschlagen; bitte Testzeilen mit Präfix %s prüfen.\n' "$prefix" >&2
        fi
    fi
    exit "$status"
}
trap cleanup EXIT

prefix="TEST-$(date '+%Y%m%d%H%M%S')-$(openssl rand -hex 4)"
passwords=()
hashes=()
for ((i = 0; i < count; i++)); do
    password=$(python3 -c 'import secrets; alphabet = "ABCDEFGHJKLMNPQRSTUVWXYZ123456789"; print("".join(secrets.choice(alphabet) for _ in range(5)))')
    hash_output=$(printf '%s\n' "$password" | htpasswd -nBiC 10 pwgen)
    hash="${hash_output#*:}"
    if [[ "$hash" != '$2y$10$'* ]]; then
        printf 'htpasswd hat keinen bcrypt-Hash mit Kostenfaktor 10 erzeugt.\n' >&2
        exit 1
    fi
    passwords+=("$password")
    hashes+=("$hash")
done

company_ids=()
{
    printf 'START TRANSACTION;\n'
    for ((i = 1; i <= count; i++)); do
        company_id="${prefix}-$(printf '%03d' "$i")"
        company_ids+=("$company_id")
        printf "INSERT INTO vm_company_data (id, nace_code, is_test, wahlgruppe, wahlbezirk, firma_1, firma_2, firma_3, firma_4) SELECT '%s', n.code, 1, b.wahlgruppe, b.wahlbezirk, 'Testunternehmen %s', '00000', 'Testort', 'Teststraße %s' FROM (SELECT code FROM vm_nace_codes ORDER BY RAND() LIMIT 1) AS n CROSS JOIN (SELECT wahlgruppe, wahlbezirk FROM stimmzettel WHERE wahlgruppe IS NOT NULL AND wahlbezirk IS NOT NULL GROUP BY wahlgruppe, wahlbezirk ORDER BY RAND() LIMIT 1) AS b;\n" "$company_id" "$company_id" "$i"
        printf "INSERT INTO vm_access_codes (id, company_id) VALUES ('%s', '%s');\n" "$company_id" "$company_id"
    done
    printf "CALL setPWGenRandom('vm_access_codes','userid8',8,'pwgen_id');\n"
    printf "CALL setPWGenRandom('vm_access_codes','username8',8,'pwgen_user');\n"
    for ((i = 0; i < count; i++)); do
        printf "UPDATE vm_access_codes SET pwgen_hash = '%s' WHERE company_id = '%s';\n" \
            "${hashes[$i]}" "${company_ids[$i]}"
    done
    printf 'COMMIT;\n'
} > "$sql_file"

seed_started=1
run_sql < "$sql_file" >/dev/null

access_codes=$(run_sql -e "
    SELECT company_id, pwgen_id, pwgen_user
    FROM vm_access_codes
    WHERE company_id LIKE '${prefix}-%'
    ORDER BY company_id;")
result_company_ids=()
pwgen_ids=()
pwgen_users=()
index=0
while IFS=$'\t' read -r company_id pwgen_id pwgen_user; do
    [[ -n "$company_id" && -n "$pwgen_id" && -n "$pwgen_user" ]] || continue
    result_company_ids+=("$company_id")
    pwgen_ids+=("$pwgen_id")
    pwgen_users+=("$pwgen_user")
    index=$((index + 1))
done <<< "$access_codes"
if (( index != count )); then
    printf 'Erwartet wurden %s angelegte Zugangscodes, gefunden wurden %s.\n' "$count" "$index" >&2
    exit 1
fi

printf 'Erstellt: %s Testunternehmen und vm_access_codes-Einträge in %s.\n' "$count" "$database"
printf 'company_id\tpwgen_id\tpwgen_user\tPasswort\n'
for ((i = 0; i < count; i++)); do
    printf '%s\t%s\t%s\t%s\n' \
        "${result_company_ids[$i]}" "${pwgen_ids[$i]}" "${pwgen_users[$i]}" "${passwords[$i]}"
done
seed_started=0
