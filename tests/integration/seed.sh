#!/usr/bin/env bash
#
# Seed the accounts the Newman collection needs.
#
# SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
# SPDX-License-Identifier: EUPL-1.2
#
# WHY A SCRIPT RATHER THAN AN INLINE COMMAND. The shared workflow runs the seed
# through `eval ${{ inputs.newman-seed-command }}` — UNQUOTED — so the outer bash
# parses whatever the value expands to and any shell metacharacter is parsed at the
# wrong level. Measured on the Playwright equivalent: `( … ) && ( … )` is a hard
# syntax error, and `sh -c '… ; …'` silently splits at the OUTER level so only part
# of it runs inside the sh -c. `bash <path>` is a single word with no
# metacharacters, so eval cannot mis-parse it.
#
# Invoked from `server/`, which is why occ is called bare.

set -euo pipefail

# The embed SDK bundles. `launchpad-api-page-routes` and `launchpad-api-reach-read`
# fetch GET /apps/launchpad/embed-sdk/embed-sdk.{esm,umd}.js(.map) and assert a
# 200 with a real body. EmbedSdkController serves them from js/embed-sdk/, which
# is build output: the release tarball ships it, but CI's Newman job checks the
# app out from source and runs no frontend build, so the route answered 404 and
# twelve assertions failed (main run 49788943395). Build just the SDK here: it has
# no dependencies of its own, so webpack and webpack-cli at the versions the lock
# file pins are all it needs, a few seconds instead of a full `npm ci` + build.
# Skipped when the bundles are already there (a built checkout, a re-run).
APP_DIR="${LAUNCHPAD_APP_DIR:-apps/launchpad}"
if [ -z "${SKIP_EMBED_SDK_BUILD:-}" ] && [ ! -f "${APP_DIR}/js/embed-sdk/embed-sdk.umd.js" ]; then
	WEBPACK_VERSION="$(node -p "require('./${APP_DIR}/package-lock.json').packages['node_modules/webpack'].version")"
	WEBPACK_CLI_VERSION="$(node -p "require('./${APP_DIR}/package-lock.json').packages['node_modules/webpack-cli'].version")"
	(
		cd "${APP_DIR}"
		npx --yes -p "webpack@${WEBPACK_VERSION}" -p "webpack-cli@${WEBPACK_CLI_VERSION}" \
			webpack --config src/embed-sdk/webpack.config.cjs
	)
	test -s "${APP_DIR}/js/embed-sdk/embed-sdk.umd.js"
	test -s "${APP_DIR}/js/embed-sdk/embed-sdk.esm.js"
	echo 'built the embed SDK bundles'
fi

# The collection's `POST /api/role-feature-permissions non-admin → 403` request
# authenticates as {{regularUser}}. Without this account the variable stays
# unresolved, the request arrives with junk credentials, and the endpoint answers
# 400 (bad request) instead of 403 — so the assertion fails while testing nothing
# about authorization.
#
# Password is >= 10 chars because Nextcloud's default policy silently rejects
# shorter ones.
PASSWORD='Newman-Regular-Pw-123'

# `occ` is overridable so tests can drive this script's decision logic without
# a booted Nextcloud. It defaults to the real thing.
OCC="${OCC_CMD:-php occ}"

# Brute-force headroom for the shared runner IP. All 19 collections call from
# 127.0.0.1, and every made-up or revoked share/kiosk token they send counts as a
# failed `launchpad_share_access` attempt for that one IP. Past Nextcloud's
# default of 10 attempts the middleware answers 429 before the controller runs,
# so the last collection's REAL share read (`page#publicShare data endpoint
# serves the shared dashboard anonymously`) got a 429 HTML page on every full
# run (main dispatches 50485363266, 50532477850, 50546328366, 50561217537). The
# protection stays on and the throttling is still registered; only the cut-off
# for this one test instance moves past what the suite itself produces.
# Nextcloud 35 no longer sleeps below the cut-off, so this costs no run time.
${OCC} config:system:set auth.bruteforce.max-attempts --type=integer --value=100

if OC_PASS="$PASSWORD" ${OCC} user:add --password-from-env newman-regular; then
	echo 'seeded newman-regular'
elif ${OCC} user:info newman-regular >/dev/null 2>&1; then
	# `user:add` failed. The only tolerable reason is that the account is
	# already there from an earlier run: ask the instance rather than trusting
	# the exit code to mean one specific thing. Without this account the 403
	# assertion authenticates with unresolved credentials and the endpoint
	# answers 400, so the assertion fails while testing nothing about
	# authorization, which is the failure this seed exists to prevent.
	echo 'newman-regular already present, idempotent re-run, continuing'
else
	echo "FATAL: could not create 'newman-regular', and it does not exist afterwards." >&2
	echo 'The collection authenticates as this user to assert a 403; without it the' >&2
	echo 'request answers 400 and the assertion fails while proving nothing.' >&2
	exit 1
fi

# App passwords for the collections' admin and non-admin requests, written into
# the environment file as {{adminAppPassword}} and {{regularAppPassword}}.
# Signing in with the login password verifies a deliberately slow hash, and
# Newman's cookie jar keeps no Nextcloud session over plain http, so a
# collection that sends the login password pays that hash on every request: on
# the GitHub runners about 100 ms of the 300 ms request budget, charged to
# whichever launchpad route the request happened to call. An app password is
# checked with one indexed lookup. The committed environment file holds the
# login passwords under the same keys, so a run without this seed still works,
# only slower. Only in CI (or with NEWMAN_APP_PASSWORDS=1), so a local seed
# never writes a secret into the tracked file.
ENV_FILE="${APP_DIR}/tests/integration/local.env.json"
if [ "${GITHUB_ACTIONS:-}" = 'true' ] || [ "${NEWMAN_APP_PASSWORDS:-}" = '1' ]; then
	ADMIN_USER_NAME="${ADMIN_USER:-admin}"
	ADMIN_APP_PASSWORD="$(${OCC} user:auth-tokens:add "${ADMIN_USER_NAME}" </dev/null | grep -oE '[A-Za-z0-9]{72}' | tail -n 1)"
	REGULAR_APP_PASSWORD="$(${OCC} user:auth-tokens:add newman-regular </dev/null | grep -oE '[A-Za-z0-9]{72}' | tail -n 1)"
	if [ -z "${ADMIN_APP_PASSWORD}" ] || [ -z "${REGULAR_APP_PASSWORD}" ]; then
		echo 'FATAL: occ user:auth-tokens:add printed no app password.' >&2
		exit 1
	fi
	ADMIN_APP_PASSWORD="${ADMIN_APP_PASSWORD}" REGULAR_APP_PASSWORD="${REGULAR_APP_PASSWORD}" python3 - "${ENV_FILE}" <<'PY'
import json, os, sys
path = sys.argv[1]
with open(path, encoding="utf-8") as fh:
    env = json.load(fh)
wanted = {"adminAppPassword": os.environ["ADMIN_APP_PASSWORD"], "regularAppPassword": os.environ["REGULAR_APP_PASSWORD"]}
for value in env["values"]:
    if value.get("key") in wanted:
        value["value"] = wanted.pop(value["key"])
for key, secret in wanted.items():
    env["values"].append({"key": key, "value": secret, "type": "secret", "enabled": True})
with open(path, "w", encoding="utf-8") as fh:
    json.dump(env, fh, indent="\t")
PY
	echo 'wrote the app passwords into the Newman environment'

	# Warm the server before the first collection runs: the budget is for a
	# warm server, and without this the first request to reach each code path
	# fills OPcache for it. On run 52187403104 that was the job's first request
	# (1.6 s), the first page render (/start, 615 ms) and the first OpenRegister
	# write (the registry save, 356 ms). The registry save is undone by the
	# second one: empty values are what a fresh instance reads back.
	BASE="${BASE_URL:-http://localhost:8080}"
	warm() {
		curl -s -o /dev/null -u "${ADMIN_USER_NAME}:${ADMIN_APP_PASSWORD}" -H 'OCS-APIRequest: true' \
			-H 'Content-Type: application/json' "$@" || true
	}
	for _ in 1 2 3 4 5 6 7 8; do
		warm "${BASE}/index.php/apps/launchpad/api/admin/allowed-sites" &
		warm "${BASE}/index.php/apps/launchpad/start" &
	done
	wait
	warm -X PUT --data '{"registryUrl": "https://example.org/newman-warm-up", "registryToken": "warm-up", "registryRegister": "warm-up"}' \
		"${BASE}/index.php/apps/launchpad/api/store/config"
	warm -X PUT --data '{"registryUrl": "", "registryToken": "", "registryRegister": "", "registryName": ""}' \
		"${BASE}/index.php/apps/launchpad/api/store/config"
	echo 'warmed the server'
fi

echo 'newman seed complete'
