<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
  -
  - VersionViewBar: the bar over a dashboard page that shows an older
  - version read-only (board LpVersieBekijken), with Back to the current
  - version and Restore this version.
-->
<template>
	<div class="launchpad-version-bar" role="status" data-testid="version-view-bar">
		<History :size="20" class="launchpad-version-bar__icon" />
		<p class="launchpad-version-bar__text" data-testid="version-view-bar-text">
			<strong>{{ lead }}</strong>
			{{ detail }}
		</p>
		<div class="launchpad-version-bar__actions">
			<NcButton
				variant="secondary"
				data-testid="version-view-back"
				@click="$emit('back')">
				{{ t('launchpad', 'Back to the current version') }}
			</NcButton>
			<NcButton
				v-if="canRestore"
				variant="primary"
				:disabled="busy"
				data-testid="version-view-restore"
				@click="$emit('restore')">
				<template #icon>
					<Restore :size="20" />
				</template>
				{{ t('launchpad', 'Restore this version') }}
			</NcButton>
		</div>
	</div>
</template>

<script>
import { NcButton } from '@conduction/nextcloud-vue'
import { t } from '@nextcloud/l10n'
import History from 'vue-material-design-icons/History.vue'
import Restore from 'vue-material-design-icons/Restore.vue'
import { FLAG_PROP, NULLABLE_OBJECT_PROP } from '../../constants/propDefinitions.js'
import { versionDay, versionMoment } from '../../utils/publication.js'

/**
 * VersionViewBar: says which version the page shows and what colleagues see.
 *
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-a-person-can-view-an-older-version-on-the-page-req-versui-006
 */
export default {
	name: 'VersionViewBar',

	components: { History, NcButton, Restore },

	props: {
		/** The version shown: `versionNumber`, `createdAt`, `createdBy`, `createdByName`. */
		version: NULLABLE_OBJECT_PROP,
		/** The published version, when one is. */
		published: NULLABLE_OBJECT_PROP,
		/** Whether Restore this version is offered (not for the newest version). */
		canRestore: FLAG_PROP,
		busy: FLAG_PROP,
	},

	emits: ['back', 'restore'],

	computed: {
		/**
		 * @return {string} The bold first sentence.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-a-person-can-view-an-older-version-on-the-page-req-versui-006
		 */
		lead() {
			return t('launchpad', 'You are viewing the version of {when} by {name}.', {
				when: versionMoment(this.version?.createdAt),
				name: this.version?.createdByName || this.version?.createdBy || '',
			})
		},

		/**
		 * @return {string} Who sees this view and what colleagues see.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-a-person-can-view-an-older-version-on-the-page-req-versui-006
		 */
		detail() {
			if (!this.published) {
				return t('launchpad', 'Only you see this view; colleagues see nothing until a version is published.')
			}
			if (this.published.versionNumber === this.version?.versionNumber) {
				return t('launchpad', 'This is the version colleagues see.')
			}
			return t('launchpad', 'Only you see this view; colleagues see the version of {when}.', {
				when: versionDay(this.published.createdAt),
			})
		},
	},

	methods: { t },
}
</script>

<style scoped>
.launchpad-version-bar {
	display: flex;
	align-items: center;
	gap: 12px;
	padding: 10px 28px;
	border-bottom: 1px solid var(--color-primary-element);
	background: var(--color-primary-element-light);
	color: var(--color-main-text);
	font-size: 14px;
}

.launchpad-version-bar__icon {
	flex: none;
}

.launchpad-version-bar__text {
	flex: 1 1 auto;
	margin: 0;
	line-height: 1.45;
}

.launchpad-version-bar__actions {
	display: flex;
	flex: none;
	flex-wrap: wrap;
	gap: 8px;
}

@media (max-width: 768px) {
	.launchpad-version-bar {
		flex-wrap: wrap;
		padding: 10px 16px;
	}
}
</style>
