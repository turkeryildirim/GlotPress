#!/usr/bin/env bash
#
# Boots the integration environment: WordPress + GlotPress, seeded with fixtures, and
# generates Application Passwords for the smoke tests.
#
# Usage:
#   bin/integration/setup.sh          # boot and seed
#   bin/integration/setup.sh --reset  # drop the database and start over
#
set -euo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT="$(cd "${HERE}/../.." && pwd)"
COMPOSE=(docker compose -f "${HERE}/docker-compose.yml")
SITE_URL="${SITE_URL:-http://localhost:8088}"
STATE_DIR="${HERE}/.state"
PLUGIN_PATH="/var/www/html/wp-content/plugins/glotpress"

wp() {
	"${COMPOSE[@]}" run --rm -T cli "$@"
}

if [[ "${1:-}" == "--reset" ]]; then
	echo "Resetting environment..."
	"${COMPOSE[@]}" down -v
fi

echo "Starting containers..."
"${COMPOSE[@]}" up -d

echo -n "Waiting for WordPress at ${SITE_URL} "
for _ in $(seq 1 90); do
	if curl -fsS -o /dev/null "${SITE_URL}/wp-login.php" 2>/dev/null; then
		echo " ready."
		break
	fi
	echo -n "."
	sleep 2
done

if ! curl -fsS -o /dev/null "${SITE_URL}/wp-login.php" 2>/dev/null; then
	echo
	echo "WordPress did not come up. Container logs:" >&2
	"${COMPOSE[@]}" logs --tail 40 wordpress >&2
	exit 1
fi

if ! wp core is-installed >/dev/null 2>&1; then
	echo "Installing WordPress..."
	wp core install \
		--url="${SITE_URL}" \
		--title="GlotPress Integration" \
		--admin_user=admin \
		--admin_password=admin \
		--admin_email=admin@example.com \
		--skip-email
fi

# GlotPress refuses to load without a custom permalink structure, so set it before activating.
echo "Configuring permalinks..."
wp rewrite structure '/%postname%/' --hard >/dev/null
wp rewrite flush --hard >/dev/null

echo "Activating GlotPress..."
wp plugin activate glotpress

echo "Seeding data..."
wp eval-file "${PLUGIN_PATH}/bin/integration/seed.php"

mkdir -p "${STATE_DIR}"
chmod 700 "${STATE_DIR}"

# Application Passwords are generated once and reused; creating them again each run would
# leave a trail of unused passwords in the database.
create_password() {
	local login="$1"
	local file="${STATE_DIR}/${login}.password"

	if [[ -s "${file}" ]]; then
		return
	fi

	local password
	password="$(wp user application-password create "${login}" integration-smoke --porcelain)"

	if [[ -z "${password}" ]]; then
		echo "Could not create an application password for ${login}." >&2
		exit 1
	fi

	printf '%s' "${password}" > "${file}"
	chmod 600 "${file}"
}

echo "Generating application passwords..."
create_password admin
create_password translator
create_password stranger

cat > "${STATE_DIR}/env" <<EOF
SITE_URL=${SITE_URL}
ADMIN_USER=admin
TRANSLATOR_USER=translator
STRANGER_USER=stranger
EOF

echo
echo "Integration environment ready at ${SITE_URL}"
echo "  GlotPress:        ${SITE_URL}/glotpress/"
echo "  REST namespace:   ${SITE_URL}/wp-json/glotpress/v1"
echo "  Smoke tests:      bin/integration/smoke.sh"
