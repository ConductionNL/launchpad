#!/usr/bin/env node
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Dry run: would these dashboards read cleanly as the shared page JSON
 * (`cnPage` v1), and write back unchanged? Writes nothing.
 *
 *   node scripts/cnpage-dry-run.mjs                 # every demo seed in data/demo-seed
 *   node scripts/cnpage-dry-run.mjs export.json ... # an export of /api/dashboards, a dump
 *
 * Exits 1 when a dashboard has a problem or does not round-trip.
 */

import { readdirSync, readFileSync } from 'node:fs'
import { dirname, join, relative } from 'node:path'
import { fileURLToPath } from 'node:url'
import { dryRunCnPages, findDashboards } from '../src/services/cnPageMigration.js'

const root = join(dirname(fileURLToPath(import.meta.url)), '..')
const seeds = join(root, 'data', 'demo-seed')
const files = process.argv.length > 2
	? process.argv.slice(2)
	: readdirSync(seeds).filter((name) => name.endsWith('.json')).sort().map((name) => join(seeds, name))

let failed = false
for (const file of files) {
	const dashboards = findDashboards(JSON.parse(readFileSync(file, 'utf8')))
	if (dashboards.length === 0) {
		continue
	}
	const report = dryRunCnPages(dashboards)
	const bad = report.problems.length > 0 || report.lossy.length > 0
	failed = failed || bad
	console.log(`${bad ? 'FAIL' : 'ok  '} ${relative(process.cwd(), file)}: ${report.ok}/${report.dashboards} dashboards, ${report.widgets} widgets`)
	for (const entry of report.problems) {
		console.log(`     ${entry.id}: ${entry.problems.join('; ')}`)
	}
	for (const id of report.lossy) {
		console.log(`     ${id}: does not write back unchanged`)
	}
}
process.exit(failed ? 1 : 0)
