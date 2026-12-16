<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="sharing-embed" data-test="sharing-embed">
		<h3 class="sharing-embed__title">
			{{ t('launchpad', 'Embed on your website') }}
		</h3>
		<p class="sharing-embed__hint">
			{{
				t(
					'launchpad',
					'Show this dashboard, or one of its widgets, on another website with an embed token.',
				)
			}}
		</p>

		<NcNoteCard v-if="issued" type="warning" data-test="sharing-embed-issued">
			<p>
				{{
					t(
						'launchpad',
						'Token {name} has been created. Copy it now: it is not shown again.',
						{ name: issued.name },
					)
				}}
			</p>
			<code class="sharing-embed__jwt" data-test="sharing-embed-jwt">{{
				issued.jwt
			}}</code>
			<div class="sharing-embed__row">
				<NcButton
					data-test="sharing-embed-copy"
					@click="copy(issued.jwt, 'jwt')">
					{{
						copied === 'jwt'
							? t('launchpad', 'Copied')
							: t('launchpad', 'Copy')
					}}
				</NcButton>
				<NcButton
					variant="tertiary"
					data-test="sharing-embed-issued-done"
					@click="issued = null">
					{{ t('launchpad', 'Done') }}
				</NcButton>
			</div>
		</NcNoteCard>

		<!-- Withdraw asks for the reason, as the admin Embeds tab does. -->
		<RevokeEmbedTokenDialog
			v-if="revoking !== null"
			open
			:name="revoking.name"
			@confirm="revoke"
			@update:open="closeRevoke" />

		<NcNoteCard v-if="error !== ''" type="error" data-test="sharing-embed-error">
			{{ error }}
		</NcNoteCard>

		<EmbedTokenForm
			v-if="creating"
			:dashboards="[dashboardOption]"
			:themes="[]"
			:defaults="formDefaults"
			:saving="saving"
			@submit="create"
			@cancel="creating = false" />

		<template v-else>
			<NcLoadingIcon v-if="loading" />
			<p
				v-else-if="tokens.length === 0"
				class="sharing-embed__hint"
				data-test="sharing-embed-empty">
				{{ t('launchpad', 'No embed tokens for this dashboard yet.') }}
			</p>
			<!-- #3864: a card per token, so name, what it shows, the site, the
			     state and Withdraw stay inside the dialog at any width. -->
			<ul v-else class="sharing-embed__list" data-test="sharing-embed-table">
				<li
					v-for="token in tokens"
					:key="token.id"
					class="sharing-embed__card"
					:class="{ 'sharing-embed__selected': token.id === selectedId }"
					:data-test="'sharing-embed-row-' + token.id">
					<button
						type="button"
						class="sharing-embed__card-main"
						:aria-pressed="token.id === selectedId ? 'true' : 'false'"
						@click="selectedId = token.id">
						<span class="sharing-embed__card-name">{{
							token.name
						}}</span>
						<span class="sharing-embed__card-fact">
							<span class="sharing-embed__card-term">{{
								t('launchpad', 'Shows')
							}}</span>
							{{ subjectLabel(token) }}
						</span>
						<span class="sharing-embed__card-fact">
							<span class="sharing-embed__card-term">{{
								t('launchpad', 'Allowed website')
							}}</span>
							{{ (token.hostOrigins || []).join(', ') }}
						</span>
						<span
							class="sharing-embed__card-fact"
							:data-test="'sharing-embed-state-' + token.id"
							>{{ stateLabel(token) }}</span
						>
					</button>
					<NcButton
						v-if="!token.revokedAt"
						variant="tertiary"
						:aria-label="
							t('launchpad', 'Withdraw {name}', { name: token.name })
						"
						:data-test="'sharing-embed-withdraw-' + token.id"
						@click.stop="revoking = token">
						{{ t('launchpad', 'Withdraw') }}
					</NcButton>
				</li>
			</ul>

			<div
				v-if="selected"
				class="sharing-embed__code"
				data-test="sharing-embed-code">
				<label class="sharing-embed__label" for="sharing-embed-code">
					{{ t('launchpad', 'Code for the website') }}
				</label>
				<textarea
					id="sharing-embed-code"
					readonly
					rows="3"
					:value="code"
					@focus="$event.target.select()" />
				<div class="sharing-embed__row">
					<NcButton
						variant="tertiary"
						data-test="sharing-embed-copy-code"
						@click="copy(code, 'code')">
						{{
							copied === 'code'
								? t('launchpad', 'Copied')
								: t('launchpad', 'Copy code')
						}}
					</NcButton>
				</div>
			</div>

			<div class="sharing-embed__row">
				<NcButton
					variant="secondary"
					data-test="sharing-embed-new"
					@click="creating = true">
					{{ t('launchpad', 'Create new embed token') }}
				</NcButton>
			</div>
		</template>
	</div>
</template>

<script>
import { NcButton, NcLoadingIcon, NcNoteCard } from '@conduction/nextcloud-vue'
import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import RevokeEmbedTokenDialog from '../../../dialogs/RevokeEmbedTokenDialog.vue'
import EmbedTokenForm from '../../admin/embed/EmbedTokenForm.vue'
import { NULLABLE_OBJECT_PROP } from '../../../constants/propDefinitions.js'
import { api } from '../../../services/api.js'
import { embedApi, embedLoadError } from '../../../services/embedApi.js'
import {
	embedWidgetName,
	ensureWidgetCatalog,
	revokeReasonLabel,
	widgetCatalog,
} from '../../../utils/embedSubject.js'
import {
	embedCode,
	tokensForDashboard,
	tokenStatus,
} from '../../../utils/embedToken.js'
import { logger } from '../../../utils/logger.js'

/**
 * SharingEmbedTokens — the "Embed on your website" part of a dashboard's
 * Sharing tab (REQ-EMB-011): the dashboard's embed tokens with what they
 * show, the allowed website, their state and Withdraw; the code for the
 * website of the selected token; and a new token, shown once. Withdrawing
 * uses the token revocation, which every render worker honours within 60
 * seconds (REQ-EMB-009).
 *
 * @spec openspec/changes/archive/2026-11-24-sharing-tab-embed-and-conversation/specs/embedded-analytics/spec.md#requirement-embed-tokens-on-the-sharing-tab-req-emb-011
 */
export default {
	name: 'SharingEmbedTokens',

	components: {
		EmbedTokenForm,
		NcButton,
		NcLoadingIcon,
		NcNoteCard,
		RevokeEmbedTokenDialog,
	},

	props: {
		/** The dashboard: {id, uuid, name}. */
		dashboard: NULLABLE_OBJECT_PROP,
	},

	data() {
		return {
			allTokens: [],
			placements: [],
			loading: true,
			saving: false,
			creating: false,
			selectedId: null,
			issued: null,
			copied: '',
			revoking: null,
			error: '',
		}
	},

	computed: {
		/**
		 * The tokens of this dashboard and its widgets.
		 *
		 * @return {Array<object>}
		 * @spec openspec/changes/archive/2026-11-24-sharing-tab-embed-and-conversation/specs/embedded-analytics/spec.md#requirement-embed-tokens-on-the-sharing-tab-req-emb-011
		 */
		tokens() {
			return tokensForDashboard(
				this.allTokens,
				this.dashboard?.uuid,
				this.placements.map((placement) => placement.id),
			)
		},

		/**
		 * The token whose code is shown.
		 *
		 * @return {object|null}
		 * @spec openspec/changes/archive/2026-11-24-sharing-tab-embed-and-conversation/specs/embedded-analytics/spec.md#requirement-embed-tokens-on-the-sharing-tab-req-emb-011
		 */
		selected() {
			return this.tokens.find((token) => token.id === this.selectedId) ?? null
		},

		/**
		 * The code for the website of the selected token, with the JWT while it is at hand.
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-24-sharing-tab-embed-and-conversation/specs/embedded-analytics/spec.md#requirement-embed-tokens-on-the-sharing-tab-req-emb-011
		 */
		code() {
			const jwt = this.issued?.id === this.selected?.id ? this.issued?.jwt : ''
			return embedCode(this.selected, this.appUrl(), jwt)
		},

		/**
		 * This dashboard as the one choice of the token form.
		 *
		 * @return {object}
		 * @spec openspec/changes/archive/2026-11-24-sharing-tab-embed-and-conversation/specs/embedded-analytics/spec.md#requirement-embed-tokens-on-the-sharing-tab-req-emb-011
		 */
		dashboardOption() {
			return {
				id: this.dashboard?.id,
				uuid: this.dashboard?.uuid,
				name: this.dashboard?.name,
			}
		},

		/**
		 * A new token starts on this dashboard.
		 *
		 * @return {object}
		 * @spec openspec/changes/archive/2026-11-24-sharing-tab-embed-and-conversation/specs/embedded-analytics/spec.md#requirement-embed-tokens-on-the-sharing-tab-req-emb-011
		 */
		formDefaults() {
			return {
				subjectType: 'dashboard',
				subjectId: this.dashboard?.uuid ?? '',
				dashboardId: this.dashboard?.id ?? null,
			}
		},
	},

	watch: {
		'dashboard.id': {
			immediate: true,
			/**
			 * Load the tokens of the dashboard that opened.
			 *
			 * @return {void}
			 * @spec openspec/changes/archive/2026-11-24-sharing-tab-embed-and-conversation/specs/embedded-analytics/spec.md#requirement-embed-tokens-on-the-sharing-tab-req-emb-011
			 */
			handler() {
				this.load()
			},
		},
	},

	methods: {
		t,

		/**
		 * Load every token and the dashboard's widget placements.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-24-sharing-tab-embed-and-conversation/specs/embedded-analytics/spec.md#requirement-embed-tokens-on-the-sharing-tab-req-emb-011
		 */
		async load() {
			if (!this.dashboard?.id) {
				this.loading = false
				return
			}
			this.loading = true
			this.error = ''
			const [tokens, detail] = await Promise.allSettled([
				embedApi.listTokens(),
				api.getDashboardById(this.dashboard.id),
				ensureWidgetCatalog(),
			])
			if (tokens.status === 'fulfilled') {
				this.allTokens = tokens.value
			} else {
				this.allTokens = []
				this.error = embedLoadError(tokens.reason)
			}
			const placements =
				detail.status === 'fulfilled' ? detail.value?.data?.placements : null
			this.placements = Array.isArray(placements) ? placements : []
			this.loading = false
		},

		/**
		 * Issue a token from the form; its JWT and code are shown once.
		 *
		 * @param {object} payload The form's payload.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-24-sharing-tab-embed-and-conversation/specs/embedded-analytics/spec.md#requirement-embed-tokens-on-the-sharing-tab-req-emb-011
		 */
		async create(payload) {
			this.saving = true
			this.error = ''
			try {
				const result = await embedApi.createToken(payload)
				this.issued = result
				this.copied = ''
				this.allTokens = await embedApi.listTokens()
				this.selectedId = result?.id ?? null
				this.creating = false
			} catch (error) {
				this.error =
					error?.response?.data?.message
					|| t('launchpad', 'The embed token could not be saved.')
				logger.error('Failed to create embed token:', error)
			} finally {
				this.saving = false
			}
		},

		/**
		 * Withdraw the token in the dialog.
		 *
		 * @param {{reason: string, notes: string}} choice The reason and notes.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-24-sharing-tab-embed-and-conversation/specs/embedded-analytics/spec.md#requirement-embed-tokens-on-the-sharing-tab-req-emb-011
		 */
		async revoke({ reason, notes }) {
			const token = this.revoking
			this.revoking = null
			this.error = ''
			try {
				const updated = await embedApi.revokeToken(token.id, reason, notes)
				this.allTokens = this.allTokens.map((item) =>
					item.id === updated.id ? updated : item,
				)
			} catch (error) {
				this.error =
					error?.response?.data?.message
					|| t('launchpad', 'The embed token could not be revoked.')
				logger.error('Failed to revoke embed token:', error)
			}
		},

		/**
		 * Close the Withdraw dialog without withdrawing.
		 *
		 * @param {boolean} open Whether the dialog stays open.
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-24-sharing-tab-embed-and-conversation/specs/embedded-analytics/spec.md#requirement-embed-tokens-on-the-sharing-tab-req-emb-011
		 */
		closeRevoke(open) {
			if (!open) {
				this.revoking = null
			}
		},

		/**
		 * Copy a text to the clipboard.
		 *
		 * @param {string} text The text.
		 * @param {string} what Which copy button was used.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-24-sharing-tab-embed-and-conversation/specs/embedded-analytics/spec.md#requirement-embed-tokens-on-the-sharing-tab-req-emb-011
		 */
		async copy(text, what) {
			try {
				await navigator.clipboard.writeText(text)
				this.copied = what
			} catch (error) {
				logger.error('Failed to copy:', error)
			}
		},

		/**
		 * The absolute address of the app.
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-24-sharing-tab-embed-and-conversation/specs/embedded-analytics/spec.md#requirement-embed-tokens-on-the-sharing-tab-req-emb-011
		 */
		appUrl() {
			const origin =
				typeof window === 'undefined' ? '' : window.location.origin
			return origin + generateUrl('/apps/launchpad')
		},

		/**
		 * What a token shows: the whole dashboard or one widget.
		 *
		 * @param {object} token The token.
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-24-sharing-tab-embed-and-conversation/specs/embedded-analytics/spec.md#requirement-embed-tokens-on-the-sharing-tab-req-emb-011
		 */
		subjectLabel(token) {
			if (token?.subject?.type !== 'widget') {
				return t('launchpad', 'The whole dashboard')
			}
			// #3863: the title the dashboard shows, as in the token form and the admin list.
			return (
				embedWidgetName(token.subject.id, this.placements, widgetCatalog())
				|| t('launchpad', 'Widget')
			)
		},

		/**
		 * A token's state: Active, Revoked with the date and reason, or Expired.
		 *
		 * @param {object} token The token.
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-24-sharing-tab-embed-and-conversation/specs/embedded-analytics/spec.md#requirement-embed-tokens-on-the-sharing-tab-req-emb-011
		 */
		stateLabel(token) {
			const status = tokenStatus(token)
			if (status === 'revoked') {
				return t('launchpad', 'Revoked on {date} ({reason})', {
					date: String(token.revokedAt).slice(0, 10),
					// #3865: in the Revoke dialog's words, translated.
					reason: revokeReasonLabel(token.revocationReason),
				})
			}
			if (status === 'expired') {
				return t('launchpad', 'Expired')
			}
			return t('launchpad', 'Active')
		},
	},
}
</script>

<style scoped>
.sharing-embed {
	display: flex;
	flex-direction: column;
	gap: 8px;
	margin-top: 16px;
}

.sharing-embed__title {
	margin: 0;
	font-size: 1em;
	font-weight: bold;
}

/* #3494: the hint size of every other hint on Sharing (.dashboard-config__hint). */
.sharing-embed__hint {
	margin: 0;
	font-size: 12px;
	color: var(--color-text-maxcontrast);
}

.sharing-embed__row {
	display: flex;
	gap: 8px;
	flex-wrap: wrap;
}

.sharing-embed__jwt {
	display: block;
	overflow-wrap: anywhere;
	font-family: monospace;
}

.sharing-embed__list {
	display: flex;
	flex-direction: column;
	gap: 8px;
	margin: 0;
	padding: 0;
	list-style: none;
}

.sharing-embed__card {
	display: flex;
	align-items: flex-start;
	gap: 8px;
	min-width: 0;
	padding: 8px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
}

.sharing-embed__card-main {
	display: flex;
	flex: 1 1 auto;
	flex-direction: column;
	gap: 2px;
	min-width: 0;
	margin: 0;
	padding: 0;
	border: 0;
	background: none;
	color: inherit;
	font: inherit;
	text-align: start;
	cursor: pointer;
}

.sharing-embed__card-name {
	font-weight: bold;
	overflow-wrap: anywhere;
}

.sharing-embed__card-fact {
	overflow-wrap: anywhere;
	white-space: normal;
}

.sharing-embed__card-term {
	color: var(--color-text-maxcontrast);
}

.sharing-embed__card-term::after {
	content: ': ';
}

.sharing-embed__card > :last-child:not(.sharing-embed__card-main) {
	flex-shrink: 0;
}

.sharing-embed__selected {
	background: var(--color-primary-element-light);
}

.sharing-embed__code textarea {
	width: 100%;
	font-family: monospace;
}

.sharing-embed__label {
	font-weight: bold;
}
</style>
