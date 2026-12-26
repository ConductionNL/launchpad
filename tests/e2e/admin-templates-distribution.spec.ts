/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Who receives which admin template, and what their copy is afterwards
 * (admin-templates REQ-TMPL-003, -004, -006, -007). The first-visit hand-out
 * (REQ-TMPL-005, -010, -019, -021) is REMOVED by organisation-default-is-a-normal-dashboard:
 * opening Launchpad makes no copy (template-reaches-member.spec.ts).
 *
 * Every account and group here is a throwaway this file makes and removes.
 * A first access is the member's own `GET /api/dashboard` (the call the page
 * makes, and the one that hands out a copy) unless the scenario is about the
 * page, in which case the member logs in and opens LaunchPad.
 *
 * Templates with widgets are seeded through the dashboard importer: the
 * widget API has no path to a template (see support/adminTemplates.ts). The
 * scenarios whose ACTION is "the admin adds, moves or removes a template
 * widget" run in admin-templates-template-widgets.spec.ts, expected red until
 * the admin may write a template's placements. configure-template-grid-layout
 * carries a never-built exclusion in the spec: no page opens a template on
 * the grid.
 *
 * Settings this file flips (allowUserDashboards, the default template, the
 * recorded shipped install of mijn-werkdag) are read first and restored in
 * afterAll.
 *
 * Gate-19 @e2e traceability:
 *   @e2e admin-templates::update-template-target-groups
 *   @e2e admin-templates::delete-a-template-with-existing-user-copies
 *   @e2e admin-templates::user-modifies-their-template-copy
 *   @e2e admin-templates::admin-deletes-template-after-distribution
 *   @e2e admin-templates::template-placements-include-tile-data
 *
 * @spec openspec/specs/admin-templates/spec.md
 */

import type { APIRequestContext } from '@playwright/test'
import type { SeedWidget, TemplateRow } from './support/adminTemplates.ts'
import type { Principal } from './support/principals.ts'

import { expect, test } from '@playwright/test'
import { loginAs } from './fixtures/secondary-user.ts'
import {
	addTitledTextWidget,
	deleteTemplates,
	getTemplate,
	importTemplate,
	placementsOf,
	readAllowUserDashboards,
	readAppConfig,
	rememberDefaultTemplate,
	restoreDefaultTemplate,
	setAllowUserDashboards,
	sortedLayout,
	textWidget,
	useTemplate,
	withoutTitle,
	writeAppConfig,
} from './support/adminTemplates.ts'
import {
	addToGroup,
	adminContext,
	API,
	createGroup,
	createPrincipal,
	removeGroup,
	removePrincipal,
} from './support/principals.ts'

const RUN = Date.now()
const STAMP = `E2E Dist ${RUN}`
const SHIPPED_KEYS = [
	'shipped_template_mijn-werkdag',
	'shipped_template_version_mijn-werkdag',
]

let admin: APIRequestContext
let allowBefore: boolean | null = null
let defaultBefore: number | null = null
const shippedBefore: Record<string, string> = {}
const templates: number[] = []
const groups: string[] = []
const principals: Principal[] = []

test.describe.configure({ mode: 'serial' })
test.setTimeout(180_000)

test.beforeAll(async () => {
	admin = await adminContext()
	allowBefore = await readAllowUserDashboards(admin)
	defaultBefore = await rememberDefaultTemplate(admin)
	for (const key of SHIPPED_KEYS) {
		shippedBefore[key] = await readAppConfig(admin, key)
	}
	// A member receives a COPY only with personal dashboards on; the one
	// scenario about them off switches it itself.
	await setAllowUserDashboards(admin, true)
})

test.afterAll(async () => {
	await deleteTemplates(admin, templates)
	for (const p of principals) {
		await removePrincipal(admin, p)
	}
	for (const g of groups) {
		await removeGroup(admin, g)
	}
	await restoreDefaultTemplate(admin, defaultBefore)
	for (const key of SHIPPED_KEYS) {
		await writeAppConfig(admin, key, shippedBefore[key] ?? '').catch(
			() => undefined,
		)
	}
	if (allowBefore !== null) {
		await setAllowUserDashboards(admin, allowBefore)
	}
	await admin.dispose()
})

/** A throwaway group this file owns. */
async function group(tag: string): Promise<string> {
	const id = await createGroup(admin, `e2e-tdist-${tag}-${RUN}`)
	groups.push(id)
	return id
}

/** A throwaway account, optionally in groups. */
async function member(tag: string, inGroups: string[] = []): Promise<Principal> {
	const p = await createPrincipal(admin, `e2e-tdist-${tag}`)
	principals.push(p)
	for (const g of inGroups) {
		await addToGroup(admin, p.username, g)
	}
	return p
}

/** Import a template this file owns. */
async function seedTemplate(
	name: string,
	options: Parameters<typeof importTemplate>[2] = {},
): Promise<TemplateRow> {
	const row = await importTemplate(admin, `${STAMP} ${name}`, options)
	templates.push(row.id)
	return row
}

function FIVE_WIDGETS(tag: string): SeedWidget[] {
	return [
		textWidget(`${tag} c1`, { x: 0, y: 0 }, { isCompulsory: 1 }),
		textWidget(`${tag} c2`, { x: 4, y: 0 }, { isCompulsory: 1, gridWidth: 8 }),
		textWidget(`${tag} c3`, { x: 0, y: 2 }, { isCompulsory: 1, gridHeight: 3 }),
		textWidget(`${tag} f1`, { x: 4, y: 2 }),
		textWidget(`${tag} f2`, { x: 8, y: 2 }),
	]
}

// Since organisation-default-is-a-normal-dashboard a member gets a template
// only by choosing it: "Use this template" forks it into a normal personal
// dashboard (REQ-TMPL-025). Such a dashboard is the member's own: no link to
// the template, so it never follows a later change of the template's
// permission level. That rule (REQ-TMPL-004) still holds for copies handed out
// before the change, which no API can make any more; it is covered by the
// unit golden PermissionServiceAccessGoldenTest (copies linked by basedOnTemplate).
test.describe('updating and deleting after members used a template (REQ-TMPL-003, -006)', () => {
	// @e2e admin-templates::update-template-target-groups
	test('a newly targeted group is offered the template and existing dashboards are untouched', async () => {
		const marketing = await group('upd-mkt')
		const sales = await group('upd-sales')
		const tpl = await seedTemplate('Retarget', {
			widgets: [textWidget(`${STAMP} retarget`, { x: 0, y: 0 })],
			targetGroups: [marketing],
		})
		const m = await member('upd-m', [marketing])
		const mCopy = await useTemplate(m.api, tpl)
		expect(mCopy.status).toBe(200)
		const mBefore = await placementsOf(m.api, mCopy.dashboard.id)

		const s = await member('upd-s', [sales])
		await expect(useTemplate(s.api, tpl)).rejects.toThrow(/404/)

		const res = await admin.put(`${API}/admin/templates/${tpl.id}`, {
			data: { targetGroups: [marketing, sales] },
		})
		expect(res.status()).toBe(200)
		expect((await getTemplate(admin, tpl.id)).template.targetGroups).toEqual([
			marketing,
			sales,
		])

		const sCopy = await useTemplate(s.api, tpl)
		expect(sCopy.status).toBe(200)
		expect(withoutTitle(sCopy.placements)).toHaveLength(1)

		expect(await placementsOf(m.api, mCopy.dashboard.id)).toEqual(mBefore)
	})

	// @e2e admin-templates::delete-a-template-with-existing-user-copies
	// @e2e admin-templates::admin-deletes-template-after-distribution
	test('deleting a template leaves the dashboards made from it working', async () => {
		const g = await group('del')
		const tpl = await seedTemplate('Deleted later', {
			widgets: FIVE_WIDGETS(`${STAMP} del`),
			targetGroups: [g],
			permissionLevel: 'add_only',
		})
		const alice = await member('del-a', [g])
		const bob = await member('del-b', [g])
		const aCopy = await useTemplate(alice.api, tpl)
		const bCopy = await useTemplate(bob.api, tpl)
		const aBefore = sortedLayout(aCopy.placements)

		const res = await admin.delete(`${API}/admin/templates/${tpl.id}`)
		expect(res.status()).toBe(200)

		for (const [who, copy] of [
			[alice, aCopy],
			[bob, bCopy],
		] as const) {
			const after = await who.api.get(`${API}/dashboard/${copy.dashboard.id}`)
			expect(after.status()).toBe(200)
			const body = await after.json()
			expect(withoutTitle(body.placements)).toHaveLength(5)
			expect(body.permissionLevel).toBe(copy.permissionLevel)
		}
		expect(
			sortedLayout(await placementsOf(alice.api, aCopy.dashboard.id)),
		).toEqual(aBefore)
	})

	// @e2e admin-templates::user-modifies-their-template-copy
	test("a member's change to their dashboard touches neither the template nor another member's", async () => {
		const g = await group('modify')
		const tpl = await seedTemplate('Modify', {
			widgets: [textWidget(`${STAMP} modify`, { x: 0, y: 0 })],
			targetGroups: [g],
			permissionLevel: 'add_only',
		})
		const alice = await member('mod-a', [g])
		const bob = await member('mod-b', [g])
		const aCopy = await useTemplate(alice.api, tpl)
		const bCopy = await useTemplate(bob.api, tpl)
		const templateBefore = sortedLayout(
			(await getTemplate(admin, tpl.id)).placements,
		)
		const bobBefore = await placementsOf(bob.api, bCopy.dashboard.id)

		const added = await addTitledTextWidget(
			alice.api,
			aCopy.dashboard.id,
			`${STAMP} alice own`,
			{ x: 0, y: 4 },
		)
		expect(added).toEqual({ created: 201, titled: 200 })
		expect(
			(await placementsOf(alice.api, aCopy.dashboard.id)).map(
				(p) => p.customTitle,
			),
		).toContain(`${STAMP} alice own`)

		expect(sortedLayout((await getTemplate(admin, tpl.id)).placements)).toEqual(
			templateBefore,
		)
		expect(await placementsOf(bob.api, bCopy.dashboard.id)).toEqual(bobBefore)
	})
})

test.describe('template widgets (REQ-TMPL-007)', () => {
	// @e2e admin-templates::template-placements-include-tile-data
	test('a tile placement is cloned with its inline tile data and renders the same', async ({
		browser,
	}) => {
		const g = await group('tile')
		const tileTitle = `${STAMP} Tegel`
		const tile: SeedWidget = {
			widgetId: 'tile',
			gridX: 0,
			gridY: 0,
			gridWidth: 2,
			gridHeight: 2,
			tileType: 'custom',
			tileTitle,
			tileIcon: 'Star',
			tileIconType: 'mdi',
			tileBackgroundColor: '#123456',
			tileTextColor: '#ffffff',
			tileLinkType: 'url',
			tileLinkValue: 'https://example.org/e2e-tile',
		}
		const tpl = await seedTemplate('Tile', {
			widgets: [tile],
			targetGroups: [g],
		})
		const source = withoutTitle((await getTemplate(admin, tpl.id)).placements)[0]
		expect(source.tileTitle).toBe(tileTitle)

		const alice = await member('tile', [g])
		const copy = await useTemplate(alice.api, tpl)
		expect(copy.status).toBe(200)
		expect(withoutTitle(copy.placements)).toHaveLength(1)
		const cloned = withoutTitle(copy.placements)[0]
		for (const field of [
			'tileType',
			'tileTitle',
			'tileIcon',
			'tileIconType',
			'tileBackgroundColor',
			'tileTextColor',
			'tileLinkType',
			'tileLinkValue',
		] as const) {
			expect(cloned[field], field).toBe(source[field])
		}

		const { context, page } = await loginAs(
			browser,
			alice.username,
			alice.password,
		)
		try {
			// The dashboard made from the template is the member's own; it is
			// not what opens first, so open it by its address.
			const slug =
				(copy.dashboard as { slug?: string }).slug ?? copy.dashboard.uuid
			await page.goto(`/index.php/apps/launchpad/${slug}`)
			const rendered = page.locator(`[data-placement-id="${cloned.id}"]`)
			await expect(rendered).toBeVisible({ timeout: 45_000 })
			await expect(rendered.getByText(tileTitle)).toBeVisible()
			await expect(
				rendered.locator('a[href="https://example.org/e2e-tile"]').first(),
			).toHaveCount(1)
		} finally {
			await context.close()
		}
	})
})
