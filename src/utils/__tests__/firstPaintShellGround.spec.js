import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const template = readFileSync(
	resolve(__dirname, '../../../templates/index.php'),
	'utf8',
)
const appRoot = readFileSync(
	resolve(
		__dirname,
		'../../../node_modules/@conduction/nextcloud-vue/src/components/CnAppRoot/CnAppRoot.vue',
	),
	'utf8',
)

// @spec openspec/changes/archive/2026-12-05-first-paint-ground-and-corners/specs/first-paint-shell/spec.md#requirement-req-fps-011-the-shell-draws-the-loaded-pages-ground-and-card-shape
describe('the first-paint shell looks like the loaded page', () => {
	it('draws the ground the mounted app root draws (pageGround)', () => {
		const mounted = (appRoot.match(
			/\.cn-app-root--page-ground #app-content-vue \{\s*background-color: ([^;]+);/,
		) ?? [])[1]
		const shell = (template.match(/\.lp-fp__c\{[^}]*background:([^;}]+)[;}]/)
			?? [])[1]
		expect(mounted).toBeDefined()
		expect(shell?.replace(/\s/g, '')).toBe(mounted.replace(/\s/g, ''))
	})

	it('carries the content region class, so a house style that repaints the loaded content region repaints the shell', () => {
		expect(template).toMatch(/<div class="lp-fp__c app-content"/)
	})

	it('reads its card corner and top line from options whose defaults are the previous look', () => {
		const card = (template.match(/\.lp-fp__d\{[^}]*\}/) ?? [''])[0]
		expect(card).toContain(
			'border-radius:var(--lp-first-paint-card-radius,12px)',
		)
		expect(card).toContain(
			'border-top:var(--lp-first-paint-card-accent,1px solid var(--sc-work-field,var(--color-border-dark)))',
		)
	})
})
