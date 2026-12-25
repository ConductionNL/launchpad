<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<!--
		The template gallery: the templates offered to this person, each a
		starting point. "Use this template" makes a normal dashboard of their
		own from it; a template is never served as a live dashboard.
	-->
	<CnDialog
		v-if="open"
		:name="t('launchpad', 'New from a template')"
		:subtitle="
			t(
				'launchpad',
				'Pick a starting point. You get your own dashboard with its widgets, and you can change everything.',
			)
		"
		size="large"
		@closing="$emit('close')"
		@update:open="onOpenChange">
		<div class="template-gallery" data-testid="template-gallery">
			<div v-if="loading" class="template-gallery__loading">
				<NcLoadingIcon :size="32" />
			</div>
			<p
				v-else-if="error"
				class="template-gallery__error"
				role="alert"
				data-testid="template-gallery-error">
				{{ error }}
			</p>
			<p
				v-else-if="templates.length === 0"
				class="template-gallery__empty"
				data-testid="template-gallery-empty">
				{{ t('launchpad', 'There are no templates for you yet.') }}
			</p>
			<ul v-else class="template-gallery__list">
				<li
					v-for="template in templates"
					:key="template.uuid"
					class="template-gallery__item"
					data-testid="template-gallery-item">
					<img
						v-if="template.previewImage"
						class="template-gallery__preview"
						:src="template.previewImage"
						alt="" />
					<div class="template-gallery__text">
						<h3 class="template-gallery__name">
							{{ template.name }}
						</h3>
						<p
							v-if="template.category"
							class="template-gallery__category">
							{{ template.category }}
						</p>
						<p
							v-if="template.description"
							class="template-gallery__description">
							{{ template.description }}
						</p>
						<p class="template-gallery__count">
							{{
								n(
									'launchpad',
									'%n widget',
									'%n widgets',
									template.widgetCount ?? 0,
								)
							}}
						</p>
					</div>
					<NcButton
						variant="primary"
						:disabled="using !== null"
						:aria-label="
							t('launchpad', 'Use the template {name}', {
								name: template.name,
							})
						"
						data-testid="template-gallery-use"
						@click="use(template)">
						{{ t('launchpad', 'Use this template') }}
					</NcButton>
				</li>
			</ul>
		</div>
	</CnDialog>
</template>

<script>
import { CnDialog, NcButton, NcLoadingIcon } from '@conduction/nextcloud-vue'
import { n, t } from '@nextcloud/l10n'
import { REQUIRED_FLAG_PROP } from '../constants/propDefinitions.js'
import { api } from '../services/api.js'

/**
 * TemplateGalleryModal: lists the templates the gallery offers the person
 * (`GET /api/templates/gallery`) and emits `use` with the chosen one. The
 * parent forks it into a normal personal dashboard (REQ-TMPL-014,
 * REQ-TMPL-018); a template is a starting point, never a live dashboard.
 *
 * @spec openspec/changes/organisation-default-is-a-normal-dashboard/tasks.md#task-4
 */
export default {
	name: 'TemplateGalleryModal',

	components: {
		CnDialog,
		NcButton,
		NcLoadingIcon,
	},

	props: {
		open: REQUIRED_FLAG_PROP,
	},

	emits: ['close', 'use'],

	/** @spec openspec/changes/organisation-default-is-a-normal-dashboard/tasks.md#task-4 */
	data() {
		return {
			templates: [],
			loading: false,
			error: '',
			using: null,
		}
	},

	watch: {
		open: {
			immediate: true,
			/**
			 * Load the gallery each time the dialog opens.
			 *
			 * @param {boolean} isOpen Whether the dialog is open.
			 * @spec openspec/changes/organisation-default-is-a-normal-dashboard/tasks.md#task-4
			 */
			handler(isOpen) {
				if (isOpen) {
					this.using = null
					this.load()
				}
			},
		},
	},

	methods: {
		t,
		n,

		/**
		 * Fetch the templates offered to the person.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/organisation-default-is-a-normal-dashboard/tasks.md#task-4
		 */
		async load() {
			this.loading = true
			this.error = ''
			try {
				const response = await api.getTemplateGallery()
				this.templates = Array.isArray(response?.data?.templates)
					? response.data.templates
					: []
			} catch {
				this.templates = []
				this.error = t('launchpad', 'The templates could not be loaded.')
			} finally {
				this.loading = false
			}
		},

		/**
		 * Hand the chosen template to the parent, once.
		 *
		 * @param {object} template A gallery entry (`uuid`, `name`).
		 * @spec openspec/changes/organisation-default-is-a-normal-dashboard/tasks.md#task-4
		 */
		use(template) {
			if (this.using !== null) {
				return
			}
			this.using = template.uuid
			/**
			 * @event use The person chose a template to start from.
			 * @type {{uuid: string, name: string}}
			 */
			this.$emit('use', { uuid: template.uuid, name: template.name })
		},

		/**
		 * Close when the shell reports it closed.
		 *
		 * @param {boolean} isOpen The shell's open state.
		 * @spec openspec/changes/organisation-default-is-a-normal-dashboard/tasks.md#task-4
		 */
		onOpenChange(isOpen) {
			if (!isOpen) {
				this.$emit('close')
			}
		},
	},
}
</script>

<style scoped>
.template-gallery__list {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
	gap: 12px;
	margin: 0;
	padding: 0;
	list-style: none;
}

.template-gallery__item {
	display: flex;
	flex-direction: column;
	gap: 8px;
	padding: 12px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
}

.template-gallery__preview {
	width: 100%;
	max-height: 120px;
	object-fit: cover;
	border-radius: var(--border-radius);
}

.template-gallery__text {
	flex: 1;
}

.template-gallery__name {
	margin: 0;
	font-size: 1rem;
	font-weight: 600;
}

.template-gallery__category,
.template-gallery__count {
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.template-gallery__description {
	margin: 4px 0;
}

.template-gallery__loading {
	display: flex;
	justify-content: center;
	padding: 24px;
}

.template-gallery__error {
	color: var(--color-error-text);
}
</style>
