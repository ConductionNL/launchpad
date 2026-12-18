<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div
		class="lp-section-heading"
		:class="{
			'lp-section-heading--no-rule': !showRule,
			'lp-section-heading--eyebrow': isEyebrow,
		}"
		data-testid="section-heading-widget">
		<div class="lp-section-heading__row">
			<h2 class="lp-section-heading__title">
				{{ title }}
			</h2>
			<a
				v-if="link"
				class="lp-section-heading__link"
				:href="link.href"
				data-testid="section-heading-link"
				>{{ link.label }}</a
			>
		</div>
		<p v-if="description" class="lp-section-heading__description">
			{{ description }}
		</p>
	</div>
</template>

<script>
import { t } from '@nextcloud/l10n'
import { OBJECT_PROP } from '../../../constants/propDefinitions.js'
import { catalogueText } from '../../../utils/catalogueText.js'

/**
 * SectionHeadingWidget: the `section-heading` widget ("Tussenkop", boards
 * LpIntranet and LpWorkspace). A heading over the widgets or app tiles that
 * follow it on the grid: a 20px bold title, one muted line of explanation
 * and a rule below, on the page ground without a card. It spans the grid's
 * full width.
 *
 * @spec openspec/specs/widgets/spec.md#requirement-req-wdg-031-a-section-heading-widget
 */
export default {
	name: 'SectionHeadingWidget',

	props: {
		/**
		 * Persisted content: `{title, description, link?: {label, href}, showRule?, style?}`.
		 * `style: 'eyebrow'` draws the title as a small uppercase label with a hex bullet.
		 *
		 * @type {{title?: string, description?: string, link?: {label: string, href: string}, showRule?: boolean, style?: string}}
		 */
		content: OBJECT_PROP,
	},

	computed: {
		/**
		 * The heading, or a placeholder while it has none.
		 *
		 * @return {string}
		 * @spec openspec/specs/widgets/spec.md#requirement-req-wdg-031-a-section-heading-widget
		 */
		title() {
			const value =
				typeof this.content?.title === 'string'
					? this.content.title.trim()
					: ''
			// The seeded start page's "At work today" reads in the reader's language.
			return (
				catalogueText(value, this.content)
				|| t('launchpad', 'Section heading')
			)
		},

		/**
		 * The line of explanation, or empty.
		 *
		 * @return {string}
		 * @spec openspec/specs/widgets/spec.md#requirement-req-wdg-031-a-section-heading-widget
		 */
		description() {
			const value =
				typeof this.content?.description === 'string'
					? this.content.description.trim()
					: ''
			return catalogueText(value, this.content)
		},

		/**
		 * The link at the heading's right (`content.link: {label, href}`),
		 * null without a label and an href.
		 *
		 * @return {{label: string, href: string}|null}
		 * @spec openspec/changes/archive/2026-12-04-section-heading-link-rule/specs/widgets/spec.md
		 */
		link() {
			const label =
				typeof this.content?.link?.label === 'string'
					? this.content.link.label.trim()
					: ''
			const href =
				typeof this.content?.link?.href === 'string'
					? this.content.link.href.trim()
					: ''
			return label !== '' && href !== '' ? { label, href } : null
		},

		/**
		 * Whether the rule under the heading shows; `content.showRule: false`
		 * leaves it out.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-12-04-section-heading-link-rule/specs/widgets/spec.md
		 */
		showRule() {
			return this.content?.showRule !== false
		},

		/**
		 * Whether the heading is an eyebrow (`content.style: 'eyebrow'`): the
		 * small uppercase row label with a hex bullet that board conduction/LpToday
		 * draws over each row of figures ("Voor jou", "Voor Conduction").
		 *
		 * @return {boolean}
		 * @spec openspec/specs/widgets/spec.md#requirement-req-wdg-031-a-section-heading-widget
		 */
		isEyebrow() {
			return this.content?.style === 'eyebrow'
		},
	},
}
</script>

<style scoped>
/* Board LpWorkspace: the title over its one line, on the grid's line, the
   rule under both; the one-row cell holds them without clipping the line.
   The one-row cell is 52px: 4px under the line and the 1px rule leave 47px,
   so the title (22px) and its line (17px) fit it. With the looser
   line heights (25 + 18px) the column overflowed by 4px, and flex-end pushed
   that overflow out at the top, where the wrapper's overflow cut off the top
   of every heading (review item 23). `safe` keeps the title in the cell even
   when a narrower row or a larger font does not fit: the overflow then goes
   down, past the line, never past the title. */
.lp-section-heading {
	display: flex;
	flex-direction: column;
	justify-content: safe flex-end;
	gap: 0;
	box-sizing: border-box;
	width: 100%;
	height: 100%;
	padding: 0 0 4px;
	border-bottom: 1px solid var(--color-border);
}

.lp-section-heading--no-rule {
	border-bottom-color: transparent;
}

.lp-section-heading__row {
	display: flex;
	align-items: baseline;
	justify-content: space-between;
	gap: 16px;
	min-width: 0;
}

.lp-section-heading__link {
	flex: none;
	color: var(--cn-widget-section-heading-link-color, var(--color-primary-element));
	font-size: 14px;
	line-height: 17px;
	text-decoration: underline;
}

.lp-section-heading__title {
	margin: 0;
	color: var(--cn-widget-section-heading-color, var(--color-main-text));
	font-size: 20px;
	font-weight: 700;
	line-height: 22px;
}

.lp-section-heading__description {
	overflow: hidden;
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-size: 14px;
	line-height: 17px;
	flex: none;
	text-overflow: ellipsis;
	white-space: nowrap;
}

/* Board conduction/LpToday's row label: 12px uppercase, spaced, muted, after
   a pointy-top hex in the primary colour. */
.lp-section-heading--eyebrow .lp-section-heading__title {
	display: inline-flex;
	align-items: center;
	gap: 8px;
	color: var(
		--cn-widget-section-heading-eyebrow-color,
		var(--color-text-maxcontrast)
	);
	font-size: 12px;
	font-weight: 600;
	letter-spacing: 0.12em;
	line-height: 16px;
	text-transform: uppercase;
}

.lp-section-heading--eyebrow .lp-section-heading__title::before {
	content: '';
	flex: none;
	width: 10px;
	height: 11px;
	background: var(
		--cn-widget-section-heading-bullet-color,
		var(--color-primary-element)
	);
	clip-path: polygon(50% 0, 100% 25%, 100% 75%, 50% 100%, 0 75%, 0 25%);
}
</style>
