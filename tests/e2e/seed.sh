#!/usr/bin/env bash
#
# Seed the accounts the Playwright suite needs.
#
# SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
# SPDX-License-Identifier: EUPL-1.2
#
# WHY A SCRIPT RATHER THAN AN INLINE COMMAND. The shared workflow runs the seed
# through `eval ${{ inputs.playwright-seed-command }}` — UNQUOTED — so the outer
# bash parses whatever the value expands to, and any shell metacharacter is
# parsed at the wrong level. `bash <path>` is a single word with no
# metacharacters, so eval cannot mis-parse it. This mirrors
# tests/integration/seed.sh, which documents the same constraint.
#
# WHAT THIS REPLACES, AND WHY IT IS NOT JUST `|| true`.
#
# This seed used to be an inline `… php occ user:add … || true`. The `|| true`
# was there for a real reason — the suite must survive a re-run against a warm
# instance where the account already exists — but it does not say "tolerate an
# account that already exists", it says "tolerate ANYTHING". A wrong password
# policy, a missing occ, a broken database, a typo in the user id: all of them
# exited 0 and let Playwright start against an instance with no grantee. The
# grant spec then authenticates as a user that does not exist and fails for a
# reason that has nothing to do with the code under test — or, worse, silently
# tests less than it appears to.
#
# So the tolerance is kept, and narrowed to the one postcondition that actually
# matters: after this script, the account EXISTS. `user:add` failing is not
# itself an error; `user:add` failing while the account is still absent is.
# That question is answered by asking the instance, not by parsing an error
# message (which is localised and version-dependent).
#
# Invoked from `server/`, which is why occ is called bare.

set -euo pipefail

# The grant spec needs a second, non-admin account to be the share recipient;
# a grant to yourself proves nothing.
# The accounts the suite needs, as `uid:password` pairs.
#
#   e2e-grantee — the object-grant recipient (manifest-grants spec).
#   recipient   — the share target for dashboard-sharing.spec.ts. That spec
#                 reads LAUNCHPAD_E2E_SHAREE (default `recipient`) and resets
#                 the password itself via the OCS provisioning API before the
#                 recipient-side scenario logs in, so what it needs from here
#                 is only that the ACCOUNT EXISTS. Without it the whole file
#                 was excluded from the job — 4 of 4 failing for want of a
#                 second user to be.
readonly SEED_ACCOUNTS=(
	'e2e-grantee:E2eGranteePw123'
	'recipient:Recipient-e2e-A1!'
)

OCC="${OCC_CMD:-php occ}"

# Apps a Nextcloud release ships but the nextcloud/server git checkout does not
# contain. Activity backs the activity feed, versioning and resync specs,
# notifications the resync and catalogue notices, recommendations the "an app
# that comes up adds its widget" spec. Each repository commits its built js/,
# so a clone of the branch matching the server's major version is the app as a
# release ships it, with no frontend build. A clone that fails is a warning,
# not a stop: the specs that read the app name its absence themselves.
readonly SHIPPED_APPS=(activity notifications recommendations)
NC_MAJOR="$(${OCC} status --output=json 2>/dev/null | php -r '$s = json_decode(stream_get_contents(STDIN), true); echo explode(".", (string)($s["version"] ?? ""))[0];')"
for app in "${SHIPPED_APPS[@]}"; do
	if [ ! -d "apps/${app}" ]; then
		ref="stable${NC_MAJOR}"
		git ls-remote --exit-code --heads "https://github.com/nextcloud/${app}.git" "${ref}" >/dev/null 2>&1 || ref=master
		if ! git clone -q --depth 1 --branch "${ref}" "https://github.com/nextcloud/${app}.git" "apps/${app}"; then
			echo "::warning::could not clone nextcloud/${app} at ${ref}; specs that read it will say so"
			continue
		fi
		# Notifications loads composer's vendor/autoload.php, which the
		# repository does not commit. An app that cannot load breaks every
		# later `occ upgrade`, so one whose install fails is taken out again.
		if grep -qs 'vendor/autoload.php' "apps/${app}/composer/autoload.php" && [ ! -d "apps/${app}/vendor" ] \
			&& ! composer install --no-dev --no-interaction --quiet --working-dir="apps/${app}"; then
			echo "::warning::composer install failed for ${app}; leaving it out"
			rm -rf "apps/${app}"
			continue
		fi
	fi
	if ${OCC} app:enable "${app}"; then
		echo "enabled ${app}"
	else
		echo "::warning::could not enable ${app}; specs that read it will say so"
	fi
done

# Deck is the other app's page that header-search-is-core compares LaunchPad's
# top bar against (REQ-SRCH-014). Its repository commits no built js/, so it
# comes from the App Store as a release. A failure is a warning: that spec then
# meets a "Page not found" on /apps/deck/upcoming and says so.
if [ -d apps/deck ] || [ -d custom_apps/deck ] || ${OCC} app:install deck; then
	${OCC} app:enable deck && echo "enabled deck" || echo "::warning::could not enable deck"
else
	echo "::warning::could not install deck from the App Store; header-search-is-core needs it"
fi

# Exit non-zero if ANY account could not be seeded. Each account is handled
# independently so one already-present account never masks a real failure on
# another.
# Disable Nextcloud's first-run wizard for the WHOLE INSTANCE.
#
# `global-setup.ts` dismisses it for the admin, but that is a PER-USER
# preference and the suite logs in as other people: the seeded `recipient`,
# and the throwaway accounts several specs provision mid-run. A brand-new
# account meets the wizard on first login, and it does not merely cover the
# page — it swallows clicks and keystrokes. Measured: with `recipient` seeded
# but the wizard enabled, "recipient sees the shared dashboard in their
# switcher" failed because `.launchpad-sidebar-toggle` never became
# actionable.
#
# Best-effort: an instance without the app returns non-zero, which is fine.
${OCC} app:disable firstrunwizard >/dev/null 2>&1 \
	&& echo "disabled firstrunwizard" \
	|| echo "firstrunwizard not present or already disabled — continuing"

# Run background jobs from system cron, not from page loads (WSP4, coordinator
# decision 15 Dec 2026). In the default AJAX mode every page load may fire
# GET /cron.php, and the ADR-124 performance specs measured three of them
# (389-496 ms each) inside the Workspace and floor loads of run 49285436103.
# Nothing in the e2e stack runs cron, so background jobs simply do not run
# during the suite; no spec relies on them. Best-effort, like the wizard.
${OCC} background:cron >/dev/null 2>&1 \
	&& echo "background jobs set to cron (no cron.php in page loads)" \
	|| echo "could not set background jobs to cron; continuing" >&2

rc=0
for entry in "${SEED_ACCOUNTS[@]}"; do
	uid="${entry%%:*}"
	password="${entry#*:}"

	if OC_PASS="${password}" ${OCC} user:add --password-from-env "${uid}"; then
		echo "seeded ${uid}"
		continue
	fi

	if ${OCC} user:info "${uid}" >/dev/null 2>&1; then
		echo "${uid} already present — idempotent re-run, continuing"
		continue
	fi

	echo "FATAL: could not create '${uid}', and it does not exist afterwards." >&2
	echo "The Playwright suite needs this account; starting without it would" >&2
	echo "fail for a reason unrelated to the code under test." >&2
	rc=1
done

# ── Settle the support note for every seeded account ─────────────────────────
# SAME SHAPE AS THE WIZARD ABOVE, ONE DIALOG FURTHER ON. `CnAppRoot` mounts
# `CnSupportDialog` on a user's first visit, and it is an `aria-modal` overlay
# that INTERCEPTS POINTER EVENTS rather than merely covering the page.
#
# `global-setup.ts` records it as seen, but through the logged-in admin's own
# preference, and the marker is PER USER. So the suite settles it for exactly
# one of the people it logs in as. Measured after the wizard and the select
# z-index were fixed: "recipient sees the shared dashboard in their switcher"
# was the last failure standing in dashboard-sharing, and the call log named
# `data-testid-modal="cn-support-dialog"` intercepting a
# `.launchpad-sidebar-toggle` the same log calls visible, enabled and stable.
#
# Written with occ rather than through the API because occ is the only thing
# here that can write ANOTHER user's preference: the app's
# `/api/preferences/support-dialog-seen` endpoint writes the caller's own.
#
# Best-effort per account, like the wizard above: a failure here costs a masked
# click, not a wrong result, and should not stop the suite from starting.
for entry in "${SEED_ACCOUNTS[@]}"; do
	uid="${entry%%:*}"
	if ${OCC} user:setting "${uid}" launchpad pref_support-dialog-seen 1 >/dev/null 2>&1; then
		echo "settled the support note for ${uid}"
	else
		echo "could not settle the support note for ${uid} — continuing" >&2
	fi
done


# ── Settle the demo-data decision ────────────────────────────────────────────
# 🔴 OR THE SETUP WIZARD MASKS EVERY CLICK. ADR-111 added an OPTIONAL
# `demo-data` step, and CnAppRoot opens the non-gating wizard as a full modal
# mask while ANY optional step that is not info/summary is reported not-done —
# in every fresh browser context, so once per spec.
#
# Measured on this app's development at the ADR-111 merge: clicks failed with
# "locator resolved to <button ...> - attempting click action", the call log
# naming <ol class="cn-wizard-dialog__progress"> as the interceptor. The element
# was found; the click never landed.
#
# SKIPPED, not installed: recording the decision is what closes the wizard.
# Installing would push the app's whole demo dataset into every list the suite
# asserts on. `demo-data-setup-step.spec.ts` exercises the install deliberately.
#
# Uses the workflow's own exported credentials rather than this script's, so it
# does not depend on where in the file it sits.
#
# Tolerant on purpose: an app whose wizard has no demo-data step answers 400
# here, and that is not a seeding failure.
DEMO_BASE="${BASE_URL:-${NEXTCLOUD_URL:-http://localhost:8080}}"
DEMO_CODE="$(curl -sS -o /dev/null -w '%{http_code}' --max-time 300 \
	-u "${ADMIN_USER:-admin}:${ADMIN_PASSWORD:-admin}" -X POST \
	-H 'Content-Type: application/json' -H 'OCS-APIRequest: true' --data '{}' \
	"${DEMO_BASE}/index.php/apps/launchpad/api/setup/action/skip-demo-data" || echo 000)"
echo "[ci-seed] POST setup/action/skip-demo-data -> HTTP ${DEMO_CODE}"
exit "${rc}"
