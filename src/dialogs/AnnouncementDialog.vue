<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<!-- Board LpEditAnnouncement (REQ-ANN-006): the form in the dialog
	     shell over the Announcements tab, the form at the left and "This is
	     how it looks" at the right. -->
	<CnDialog
		:name="heading"
		:kicker="t('launchpad', 'Announcements')"
		size="large"
		class="announcement-dialog"
		data-test="announcement-editor"
		@closing="requestClose">
		<div class="announcement-editor">
			<div class="announcement-editor__columns">
				<form
					id="announcement-editor-form"
					class="announcement-editor__form"
					data-test="announcement-editor-form"
					@submit.prevent="submit">
					<!-- REQ-ANN-006 (board LpEditAnnouncement): the language the title and
					     text edit; every other field is the same for every language. -->
					<CnLanguageSwitch
						v-model="activeLanguage"
						:options="languageOptions"
						:primary="form.language"
						:help="languageHelp"
						:manageable="true"
						:addableLanguages="addableLanguages"
						testIdPrefix="editor"
						@add="addLanguage"
						@makePrimary="makePrimary"
						@remove="removingLanguage = $event" />
					<CnTranslatableTextField
						v-model="form.title"
						as="text"
						:label="t('launchpad', 'Title')"
						:required="true"
						data-test="editor-title" />
					<CnTranslatableTextField
						v-model="form.body"
						as="textarea"
						:label="t('launchpad', 'Text')"
						data-test="editor-body" />
					<NcSelect
						v-model="form.targetGroups"
						:options="groupOptions"
						:multiple="true"
						:reduce="(option) => option.id"
						label="displayName"
						:inputLabel="t('launchpad', 'Target group')"
						:placeholder="t('launchpad', 'Everyone')"
						data-test="editor-groups" />

					<!-- REQ-ANN-006 (board LpAnnouncements): the kind as two choice cards. -->
					<fieldset
						class="announcement-editor__kinds"
						data-test="editor-kind">
						<legend>{{ t('launchpad', 'Kind') }}</legend>
						<label
							v-for="option in kindOptions"
							:key="option.value"
							class="announcement-editor__kind"
							:class="{
								'announcement-editor__kind--chosen':
									form.kind === option.value,
							}"
							:data-test="`editor-kind-${option.value}`">
							<input
								v-model="form.kind"
								class="announcement-editor__kind-input"
								type="radio"
								name="announcement-kind"
								:value="option.value" />
							<span
								class="announcement-editor__kind-radio"
								aria-hidden="true" />
							<span class="announcement-editor__kind-text">
								<span class="announcement-editor__kind-label">{{
									option.label
								}}</span>
								<span class="announcement-editor__kind-hint">{{
									option.hint
								}}</span>
							</span>
						</label>
					</fieldset>

					<template v-if="form.kind === 'notice'">
						<NcSelect
							v-model="form.level"
							:options="levelOptions"
							:inputLabel="t('launchpad', 'Level')"
							:reduce="(option) => option.value"
							label="label"
							:clearable="false"
							data-test="editor-level" />
					</template>
					<template v-else>
						<!-- REQ-ANN-020: several categories, picked from the existing ones or typed new. -->
						<NcSelect
							v-model="form.categories"
							:options="categoryOptions"
							:multiple="true"
							:taggable="true"
							:pushTags="true"
							:inputLabel="t('launchpad', 'Categories')"
							:placeholder="t('launchpad', 'Pick or type a category')"
							data-test="editor-category" />
						<!-- REQ-ANN-007: ask the audience to confirm they have read it, before a date. -->
						<NcCheckboxRadioSwitch
							v-model="form.requiresConfirmation"
							data-test="editor-requires-confirmation">
							{{ t('launchpad', 'Ask for read confirmation') }}
						</NcCheckboxRadioSwitch>
						<label
							v-if="form.requiresConfirmation"
							class="announcement-editor__label">
							{{ t('launchpad', 'Confirm before (optional)') }}
							<input
								v-model="form.confirmBefore"
								type="date"
								data-test="editor-confirm-before" />
						</label>
						<NcCheckboxRadioSwitch
							v-model="form.allowComments"
							data-test="editor-comments">
							{{ t('launchpad', 'Allow comments and following') }}
						</NcCheckboxRadioSwitch>
					</template>

					<div class="announcement-editor__times">
						<label class="announcement-editor__label">
							{{ t('launchpad', 'Publish on (optional)') }}
							<input
								v-model="form.publishAt"
								type="datetime-local"
								data-test="editor-publish-at" />
						</label>
						<!-- REQ-ANN-001 (board LpAnnouncements): every announcement has an
						     end time, "Show until". -->
						<label class="announcement-editor__label">
							{{ t('launchpad', 'Show until') }}
							<input
								v-model="form.expiresAt"
								type="datetime-local"
								required
								:aria-invalid="showEndTimeError ? 'true' : null"
								:aria-describedby="
									showEndTimeError
										? 'announcement-editor-show-until-hint announcement-editor-show-until-error'
										: 'announcement-editor-show-until-hint'
								"
								:class="{
									'announcement-editor__input--invalid':
										showEndTimeError,
								}"
								data-test="editor-expires-at"
								@blur="expiresTouched = true" />
						</label>
					</div>
					<p
						id="announcement-editor-show-until-hint"
						class="announcement-editor__hint"
						data-test="editor-show-until-hint">
						{{
							t(
								'launchpad',
								'After this time the announcement disappears from every dashboard.',
							)
						}}
					</p>
					<!-- #3464: the end-time problem marks "Show until" itself, not a line at the foot. -->
					<p
						v-if="showEndTimeError"
						id="announcement-editor-show-until-error"
						class="announcement-editor__field-error"
						data-test="editor-expires-error">
						{{ endTimeError }}
					</p>
				</form>

				<!-- REQ-ANN-006: "This is how it looks", a live preview that follows every field. -->
				<aside
					class="announcement-editor__preview"
					:aria-label="t('launchpad', 'This is how it looks')"
					data-test="editor-preview-pane">
					<h3 class="announcement-editor__preview-title">
						{{ t('launchpad', 'This is how it looks') }}
					</h3>
					<NoticeBanner
						v-if="form.kind === 'notice'"
						:notice="previewItem"
						:preview="true" />
					<AnnouncementCard
						v-else
						:announcement="previewItem"
						:preview="true" />
					<p
						class="announcement-editor__hint"
						data-test="editor-preview-note">
						{{ previewNote }}
					</p>
					<p v-if="visibleUntil" data-test="editor-visible-until">
						{{
							t('launchpad', 'Visible until {when}', {
								when: visibleUntil,
							})
						}}
					</p>
					<p data-test="editor-reach">
						{{
							n(
								'launchpad',
								'Reaches {count} person',
								'Reaches {count} people',
								reach,
								{ count: reach },
							)
						}}
					</p>
					<form
						class="announcement-editor__preview-as"
						@submit.prevent="checkPreviewAs">
						<!-- A person is searched and picked, not typed as a user
						     id (#3467). -->
						<NcSelect
							:modelValue="previewAsOption"
							class="announcement-editor__preview-as-field"
							:inputLabel="t('launchpad', 'Preview as')"
							:placeholder="t('launchpad', 'Search for a person')"
							:options="previewAsOptions"
							:loading="previewAsLoading"
							:filterable="false"
							label="displayName"
							trackBy="id"
							data-test="editor-preview-as"
							@search="searchPreviewAs"
							@update:modelValue="pickPreviewAs" />
						<NcButton
							type="submit"
							class="announcement-editor__preview-as-check"
							variant="secondary"
							:disabled="previewAs.trim() === ''">
							{{ t('launchpad', 'Check') }}
						</NcButton>
					</form>
					<p
						v-if="previewAsAnswer !== null"
						data-test="editor-preview-as-answer">
						{{
							previewAsAnswer
								? t('launchpad', '{user} sees this announcement', {
										user: previewAsUser,
									})
								: t(
										'launchpad',
										'{user} does not see this announcement',
										{ user: previewAsUser },
									)
						}}
					</p>
				</aside>
			</div>

			<p
				v-if="error"
				class="announcement-editor__error"
				role="alert"
				data-test="editor-error">
				{{ error }}
			</p>
		</div>
		<!-- REQ-ANN-006: End now and Delete at the left for a stored
		     announcement; Cancel and the primary action at the right. -->
		<template #footer>
			<div class="announcement-editor__actions">
				<div
					v-if="announcement && announcement.uuid"
					class="announcement-editor__actions-start">
					<NcButton
						v-if="isActive"
						variant="secondary"
						:disabled="busy"
						data-test="editor-end"
						@click="$emit('end')">
						{{ t('launchpad', 'End now') }}
					</NcButton>
					<NcButton
						variant="error"
						:disabled="busy"
						data-test="editor-delete"
						@click="$emit('delete')">
						{{ t('launchpad', 'Delete') }}
					</NcButton>
				</div>
				<NcButton
					variant="tertiary"
					:disabled="busy"
					data-test="editor-cancel"
					@click="requestClose">
					{{ t('launchpad', 'Cancel') }}
				</NcButton>
				<!-- Ruben 19 Dec 2026: a disabled Publish says why, next to it. -->
				<p
					v-if="publishBlocker !== ''"
					id="announcement-editor-publish-reason"
					class="announcement-editor__publish-reason"
					role="status"
					data-test="editor-publish-reason">
					{{ publishBlocker }}
				</p>
				<NcButton
					variant="primary"
					:disabled="busy || publishBlocker !== ''"
					:aria-describedby="
						publishBlocker !== ''
							? 'announcement-editor-publish-reason'
							: null
					"
					data-test="editor-publish"
					@click="submit">
					{{ primaryLabel }}
				</NcButton>
			</div>
		</template>
		<DiscardChangesDialog
			v-if="askDiscard"
			@discard="$emit('close')"
			@keep="askDiscard = false" />
		<CnConfirmDialog
			v-if="removingLanguage"
			:open="true"
			:name="
				t('launchpad', 'Remove {language}?', {
					language: languageName(removingLanguage),
				})
			"
			:message="
				t(
					'launchpad',
					'The title and text in {language} are removed from this announcement.',
					{ language: languageName(removingLanguage) },
				)
			"
			:confirmLabel="t('launchpad', 'Remove')"
			variant="error"
			data-test="editor-remove-language-confirm"
			@confirm="removeLanguage(removingLanguage)"
			@close="removingLanguage = null" />
	</CnDialog>
</template>

<script>
import {
	CnConfirmDialog,
	CnDialog,
	CnLanguageSwitch,
	CnTranslatableTextField,
} from '@conduction/nextcloud-vue'
import {
	baseLanguage,
	resolveWidgetText,
	setWidgetText,
	trimWidgetText,
	WIDGET_TEXT_LANGUAGE,
	widgetLanguageName,
	widgetTextIn,
} from '@conduction/nextcloud-vue/src/utils/widgetText.js'
import { getLanguage, n, t } from '@nextcloud/l10n'
import { NcButton, NcCheckboxRadioSwitch, NcSelect } from '@nextcloud/vue'
import { computed } from 'vue'
import AnnouncementCard from '../components/Announcements/AnnouncementCard.vue'
import NoticeBanner from '../components/Announcements/NoticeBanner.vue'
import DiscardChangesDialog from './DiscardChangesDialog.vue'
import { LANGUAGE_CODES } from '../constants/languageCodes.js'
import { announcementsApi } from '../services/announcementsApi.js'
import { announcementCategories } from '../utils/announcementCategory.js'
import { logger } from '../utils/logger.js'
import { readerDateLocale } from '../utils/readerDateLocale.js'

/**
 * A `datetime-local` value as an ISO string with the browser's offset, or null when empty.
 *
 * @param {string} value The input value.
 * @return {string|null}
 */
export function toIso(value) {
	return toIsoValue(value)
}

/**
 * An ISO time as a `datetime-local` value in the browser's time zone, '' when empty.
 *
 * @param {string|null} iso The stored time.
 * @return {string}
 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
 */
export function toLocalInput(iso) {
	if (!iso) {
		return ''
	}
	const date = new Date(iso)
	if (Number.isNaN(date.getTime())) {
		return ''
	}
	const pad = (value) => String(value).padStart(2, '0')
	return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`
}

/**
 * The language a new announcement is written in: the author's Nextcloud
 * language (REQ-ATL-003).
 *
 * @return {string} A base language code.
 * @spec openspec/specs/announcement-texts-per-language/spec.md#requirement-the-primary-language-is-a-field-of-the-announcement-req-atl-003
 */
export function authorLanguage() {
	try {
		return baseLanguage(getLanguage()) || 'en'
	} catch {
		return 'en'
	}
}

/**
 * The languages a stored announcement has, the primary first.
 *
 * @param {object} item The announcement as the manager API sends it.
 * @return {string[]}
 * @spec openspec/specs/announcement-texts-per-language/spec.md#requirement-the-primary-language-is-a-field-of-the-announcement-req-atl-003
 */
export function storedLanguages(item) {
	const primary = baseLanguage(item.language) || authorLanguage()
	const listed = Array.isArray(item.languages)
		? item.languages.map(baseLanguage).filter(Boolean)
		: []
	return [primary, ...listed.filter((code) => code !== primary)]
}

/**
 * The form fields of a stored announcement, for Edit on the Announcements tab.
 *
 * @param {object} item The stored announcement.
 * @return {object} The form.
 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
 */
export function formFromAnnouncement(item) {
	return {
		kind: item.kind === 'notice' ? 'notice' : 'news',
		// A plain text or a language map, edited per language (REQ-ATL-002).
		language: baseLanguage(item.language) || authorLanguage(),
		title: item.title ?? '',
		body: item.body ?? '',
		categories: announcementCategories(item),
		targetGroups: Array.isArray(item.targetGroups) ? [...item.targetGroups] : [],
		level: item.level || 'info',
		dismissible: true,
		allowComments: item.allowComments !== false,
		publishAt: toLocalInput(item.publishAt),
		expiresAt: toLocalInput(item.expiresAt),
		requiresConfirmation:
			item.requiresConfirmation === true || item.requiresConfirmation === 1,
		confirmBefore: item.confirmBefore
			? toLocalInput(item.confirmBefore).slice(0, 10)
			: '',
	}
}

/** Days a new announcement shows by default ("Show until"). */
export const DEFAULT_SHOW_DAYS = 30

/**
 * The "Show until" a new announcement starts with: DEFAULT_SHOW_DAYS after
 * now, so a form with only a title and text can be published (REQ-ANN-001).
 *
 * @param {Date} now The current moment.
 * @return {string} The `datetime-local` value.
 * @spec openspec/changes/announcement-form-explains-itself/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
 */
export function defaultExpiresAt(now) {
	const end = new Date(now.getTime() + DEFAULT_SHOW_DAYS * 24 * 60 * 60 * 1000)
	return toLocalInput(end.toISOString())
}

/**
 * Why Publish is disabled, shown next to it: a missing title, then the end
 * time's problem; '' when it can go on.
 *
 * @param {boolean} titleMissing Whether the primary title is empty.
 * @param {string} endTimeError The end-time problem, or ''.
 * @return {string}
 * @spec openspec/changes/announcement-form-explains-itself/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
 */
export function publishBlockerText(titleMissing, endTimeError) {
	if (titleMissing) {
		return t('launchpad', 'Title is required')
	}
	return endTimeError
}

/**
 * @param {string} value The input value.
 * @return {string|null}
 */
function toIsoValue(value) {
	if (!value) {
		return null
	}
	const date = new Date(value)
	return Number.isNaN(date.getTime()) ? null : date.toISOString()
}

/**
 * Why the form cannot go on: no end time, or an end time not after the
 * publish time; '' when it can (REQ-ANN-001).
 *
 * @param {string} publishAt The publish time (`datetime-local`), '' for when it is published.
 * @param {string} expiresAt The end time (`datetime-local`).
 * @param {Date} now The current moment, standing in for an empty publish time.
 * @return {string} The refusal, or ''.
 * @spec openspec/changes/archive/2026-11-24-announcement-show-until/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
 */
export function endTimeProblem(publishAt, expiresAt, now) {
	const end = toIso(expiresAt)
	if (end === null) {
		return t('launchpad', 'Choose until when the announcement shows')
	}
	const start = toIso(publishAt) ?? now.toISOString()
	if (new Date(end) <= new Date(start)) {
		return t('launchpad', 'The end time must be after the publish time')
	}
	return ''
}

/**
 * The "Confirm before" date as the moment it ends: the end of that day in
 * the author's time zone, or null without a date (REQ-ANN-007).
 *
 * @param {string} date The `date` input value, `YYYY-MM-DD`.
 * @return {string|null}
 * @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-an-announcement-asks-for-a-read-confirmation-req-ann-007
 */
export function confirmBeforeIso(date) {
	return date ? toIso(`${date}T23:59`) : null
}

/**
 * Why the read confirmation cannot go on: a "Confirm before" date that is
 * not after the publish time; '' when it can (REQ-ANN-007).
 *
 * @param {string} publishAt The publish time (`datetime-local`), '' for when it is published.
 * @param {string|null} confirmBefore The deadline, ISO 8601, or null.
 * @param {Date} now The current moment, standing in for an empty publish time.
 * @return {string} The refusal, or ''.
 * @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-an-announcement-asks-for-a-read-confirmation-req-ann-007
 */
export function confirmBeforeProblem(publishAt, confirmBefore, now) {
	if (!confirmBefore) {
		return ''
	}
	const start = toIso(publishAt) ?? now.toISOString()
	return new Date(confirmBefore) <= new Date(start)
		? t('launchpad', 'The confirm-before date must be after the publish time')
		: ''
}

/**
 * The end time as the preview names it, "30 October 17:00" in the
 * reader's language, or '' without one.
 *
 * @param {string} expiresAt The end time (`datetime-local`).
 * @param {string} [locale] BCP 47 locale.
 * @return {string}
 * @spec openspec/changes/archive/2026-11-24-announcement-show-until/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
 */
export function visibleUntilText(expiresAt, locale) {
	const iso = toIso(expiresAt)
	if (iso === null) {
		return ''
	}
	const date = new Date(iso)
	const day = date.toLocaleDateString(locale, { day: 'numeric', month: 'long' })
	const time = date.toLocaleTimeString(locale, {
		hour: '2-digit',
		minute: '2-digit',
	})
	return `${day} ${time}`
}

/**
 * The note under the preview: only the author sees it until the
 * publication time, named when there is one (REQ-ANN-006).
 *
 * @param {string} publishAt The publish time (`datetime-local`), '' for when it is published.
 * @param {string} [locale] BCP 47 locale.
 * @return {string}
 * @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
 */
export function previewNoteText(publishAt, locale) {
	const when = visibleUntilText(publishAt, locale)
	return when === ''
		? t(
				'launchpad',
				'Only you see this preview until you publish the announcement.',
			)
		: t('launchpad', 'Only you see this preview until {when}.', { when })
}

/**
 * The groups the target group picker offers, with the chosen ones that
 * the list does not hold kept, so a stored choice never disappears.
 *
 * @param {Array<object>} groups `{id, displayName}` from the server.
 * @param {Array<string>} chosen The chosen group ids.
 * @return {Array<object>}
 * @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
 */
export function groupChoices(groups, chosen) {
	const known = new Set(groups.map((group) => group.id))
	return [
		...groups,
		...chosen
			.filter((id) => !known.has(id))
			.map((id) => ({ id, displayName: id })),
	]
}

/**
 * AnnouncementDialog: the announcement form in the dialog shell, as board
 * LpEditAnnouncement draws it (kicker Announcements): the form on the left, "This is how it looks" on the right, a live preview of
 * the same card or banner readers get that follows every field without
 * saving, with the number of people the targeting reaches and "Preview as"
 * one person (REQ-ANN-004). Its footer holds Cancel and one primary action:
 * Save for a stored announcement, else Schedule, or Publish when Publish on
 * is empty or past; a stored one has End now and Delete at the left
 * (REQ-ANN-006). A
 * news item can ask for a read confirmation before a date; the preview then
 * shows "I have read this" and "Confirm before <date>" (REQ-ANN-007).
 *
 * @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-an-announcement-asks-for-a-read-confirmation-req-ann-007
 *
 * @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-authors-preview-before-publishing-req-ann-004
 * @spec openspec/changes/archive/2026-11-24-announcement-show-until/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
 */
export default {
	name: 'AnnouncementDialog',

	components: {
		AnnouncementCard,
		CnConfirmDialog,
		CnDialog,
		CnLanguageSwitch,
		CnTranslatableTextField,
		DiscardChangesDialog,
		NcButton,
		NcCheckboxRadioSwitch,
		NcSelect,
		NoticeBanner,
	},

	/**
	 * The language the title and text fields edit (REQ-ANN-006, REQ-TWT-004).
	 *
	 * @return {object}
	 * @spec openspec/specs/announcements/spec.md
	 */
	provide() {
		return { [WIDGET_TEXT_LANGUAGE]: computed(() => this.languageState) }
	},

	props: {
		/** A stored announcement to edit; null writes a new one. */
		announcement: {
			type: Object,
			default: null,
		},
	},

	emits: ['close', 'published', 'end', 'delete'],

	data() {
		const stored = this.announcement
		return {
			busy: false,
			groups: [],
			knownCategories: [],
			error: '',
			expiresTouched: false,
			uuid: stored?.uuid ?? '',
			reach: 0,
			askDiscard: false,
			initialForm: '',
			previewAs: '',
			previewAsOption: null,
			previewAsOptions: [],
			previewAsLoading: false,
			previewAsSeq: 0,
			previewAsUser: '',
			previewAsAnswer: null,
			activeLanguage: stored
				? formFromAnnouncement(stored).language
				: authorLanguage(),

			languages: stored ? storedLanguages(stored) : [authorLanguage()],
			removingLanguage: null,
			form: stored
				? formFromAnnouncement(stored)
				: {
						kind: 'news',
						language: authorLanguage(),
						title: '',
						body: '',
						categories: [],
						targetGroups: [],
						level: 'info',
						dismissible: true,
						allowComments: true,
						publishAt: '',
						expiresAt: defaultExpiresAt(new Date()),
						requiresConfirmation: false,
						confirmBefore: '',
					},
		}
	},

	computed: {
		/**
		 * @return {string} The form's heading: New or Edit announcement.
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
		 */
		heading() {
			return this.announcement
				? t('launchpad', 'Edit announcement')
				: t('launchpad', 'New announcement')
		},

		/**
		 * The footer's primary action: Save for a stored announcement,
		 * Schedule when Publish on is in the future, else Publish.
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-29-admin-sections-one-pattern/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
		 */
		primaryLabel() {
			if (this.announcement && this.announcement.uuid) {
				return t('launchpad', 'Save')
			}
			return this.scheduled
				? t('launchpad', 'Schedule')
				: t('launchpad', 'Publish')
		},

		/**
		 * The kind as two choice cards (REQ-ANN-006).
		 *
		 * @return {Array<object>}
		 * @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
		 */
		kindOptions() {
			return [
				{
					value: 'news',
					label: t('launchpad', 'News'),
					hint: t('launchpad', 'Shown in the Announcements widget.'),
				},
				{
					value: 'notice',
					label: t('launchpad', 'Maintenance notice'),
					hint: t(
						'launchpad',
						'Shown at the top of every dashboard until the end time.',
					),
				},
			]
		},

		/**
		 * @return {Array<object>} The target group picker's options.
		 * @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
		 */
		/**
		 * The categories to pick from: the ones announcements already use and the chosen ones.
		 *
		 * @return {string[]}
		 * @spec openspec/changes/announcement-multiple-categories/specs/announcements/spec.md#requirement-an-announcement-has-several-categories-req-ann-020
		 */
		categoryOptions() {
			return [
				...new Set([...this.knownCategories, ...this.form.categories]),
			].sort()
		},

		groupOptions() {
			return groupChoices(this.groups, this.form.targetGroups)
		},

		/**
		 * @return {string} Who sees the preview, and until when.
		 * @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
		 */
		previewNote() {
			return previewNoteText(this.form.publishAt, readerDateLocale())
		},

		/** @return {Array<object>} */
		levelOptions() {
			return [
				{ value: 'info', label: t('launchpad', 'Information') },
				{ value: 'warning', label: t('launchpad', 'Warning') },
			]
		},

		/**
		 * @return {object} The fields the API takes.
		 * @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-an-announcement-asks-for-a-read-confirmation-req-ann-007
		 */
		payload() {
			const isNotice = this.form.kind === 'notice'
			const asksConfirmation = !isNotice && this.form.requiresConfirmation
			const confirmBefore = asksConfirmation
				? confirmBeforeIso(this.form.confirmBefore)
				: null
			return {
				kind: this.form.kind,
				title: trimWidgetText(this.form.title),
				body: this.form.body,
				language: this.form.language,
				categories: [
					...new Set(
						this.form.categories
							.map((name) => String(name ?? '').trim())
							.filter((name) => name !== ''),
					),
				],

				targetGroups: this.form.targetGroups,
				level: isNotice ? this.form.level : null,
				dismissible: isNotice ? this.form.dismissible : false,
				allowComments: isNotice ? false : this.form.allowComments,
				publishAt: toIso(this.form.publishAt),
				expiresAt: toIso(this.form.expiresAt),
				requiresConfirmation: asksConfirmation,
				confirmBefore,
			}
		},

		/**
		 * The end time as the preview names it.
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-24-announcement-show-until/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
		 */
		visibleUntil() {
			return visibleUntilText(this.form.expiresAt, readerDateLocale())
		},

		/**
		 * Whether the publish time lies in the future, so the confirm button
		 * schedules rather than publishes.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-11-24-announcement-show-until/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
		 */
		scheduled() {
			const start = toIso(this.form.publishAt)
			return start !== null && new Date(start).getTime() > Date.now()
		},

		/**
		 * @return {boolean} Whether the stored announcement is on dashboards now
		 *   (published, started, not ended), so End now applies.
		 * @spec openspec/specs/announcements/spec.md#requirement-the-announcement-form-as-lpannouncements-draws-it-req-ann-006
		 */
		isActive() {
			const item = this.announcement
			if (!item || item.status !== 'published') {
				return false
			}
			const now = Date.now()
			const ended = item.expiresAt && new Date(item.expiresAt).getTime() <= now
			const notYet = item.publishAt && new Date(item.publishAt).getTime() > now
			return !ended && !notYet
		},

		/** @return {object} The draft as the card or banner renders it. */
		previewItem() {
			const active = this.languageState.active
			return {
				uuid: this.uuid || 'preview',
				...this.payload,
				title: resolveWidgetText(
					this.payload.title,
					active,
					this.form.language,
				),

				body: resolveWidgetText(
					this.payload.body,
					active,
					this.form.language,
				),
			}
		},

		/**
		 * The languages of the title and text, as `CnTranslatableTextField` reads them.
		 *
		 * @return {{active: string, primary: string, available: string[]}}
		 * @spec openspec/specs/announcements/spec.md
		 */
		languageState() {
			const primary = this.form.language
			const available = [
				primary,
				...this.languages.filter((code) => code !== primary),
			]
			return {
				active: available.includes(this.activeLanguage)
					? this.activeLanguage
					: primary,

				primary,
				available,
			}
		},

		/**
		 * One switch button per language: the primary marked, the others with
		 * how many of the two texts they have (board LpEditAnnouncement).
		 *
		 * @return {Array<{code: string, name: string, meta: string}>}
		 * @spec openspec/specs/announcements/spec.md
		 */
		languageOptions() {
			const { primary, available } = this.languageState
			return available.map((code) => {
				if (code === primary) {
					return {
						code,
						name: this.languageName(code),
						meta: t('launchpad', 'Primary language'),
					}
				}
				const filled = [this.form.title, this.form.body].filter(
					(value) => widgetTextIn(value, code, primary).trim() !== '',
				).length
				return {
					code,
					name: this.languageName(code),
					meta: t('launchpad', '{count} of {total}', {
						count: filled,
						total: 2,
					}),
				}
			})
		},

		/**
		 * @return {Array<{code: string, name: string}>} The languages Add language offers.
		 * @spec openspec/specs/announcements/spec.md
		 */
		addableLanguages() {
			const used = new Set(this.languageState.available)
			return LANGUAGE_CODES.filter((code) => !used.has(code)).map((code) => ({
				code,
				name: this.languageName(code),
			}))
		},

		/**
		 * @return {string} Which language a reader sees.
		 * @spec openspec/specs/announcements/spec.md
		 */
		languageHelp() {
			return t(
				'launchpad',
				'Readers see the version in their own Nextcloud language, or the primary one when there is none.',
			)
		},

		/**
		 * @return {boolean} Whether the primary language's title is empty.
		 * @spec openspec/specs/announcements/spec.md
		 */
		titleMissing() {
			return (
				widgetTextIn(
					this.form.title,
					this.form.language,
					this.form.language,
				).trim() === ''
			)
		},

		/**
		 * Why "Show until" cannot be used yet: empty, or not after the publish
		 * time; '' when it is fine. Publish (and Schedule) stay disabled while
		 * this is set (#3464).
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-24-announcement-show-until/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
		 */
		endTimeError() {
			return endTimeProblem(
				this.form.publishAt,
				this.form.expiresAt,
				new Date(),
			)
		},

		/**
		 * Why Publish (or Schedule) is disabled, '' when it is not.
		 *
		 * @return {string}
		 * @spec openspec/changes/announcement-form-explains-itself/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
		 */
		publishBlocker() {
			return publishBlockerText(this.titleMissing, this.endTimeError)
		},

		/**
		 * Whether "Show until" shows its problem: once the author filled it in
		 * or left it, never on a form nobody touched yet (#3464).
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-11-24-announcement-show-until/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
		 */
		showEndTimeError() {
			return (
				this.endTimeError !== ''
				&& (this.expiresTouched || this.form.expiresAt !== '')
			)
		},
	},

	watch: {
		'form.targetGroups': {
			/** @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006 */
			handler() {
				this.loadReach()
			},

			deep: true,
		},
	},

	/** @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006 */
	mounted() {
		this.initialForm = JSON.stringify(this.form)
		this.loadGroups()
		this.loadCategories()
		this.loadReach()
		this.searchPreviewAs('')
	},

	methods: {
		/**
		 * A language's name in the viewer's language.
		 *
		 * @param {string} code The language.
		 * @return {string}
		 * @spec openspec/specs/announcements/spec.md
		 */
		languageName(code) {
			return widgetLanguageName(code)
		},

		/**
		 * Add a language and edit it.
		 *
		 * @param {string} code The language.
		 * @return {void}
		 * @spec openspec/specs/announcements/spec.md
		 */
		addLanguage(code) {
			if (!this.languages.includes(code)) {
				this.languages = [...this.languages, code]
			}
			this.activeLanguage = code
		},

		/**
		 * Make a language primary: plain texts become maps of the old
		 * primary first, so no text changes language (REQ-ATL-003).
		 *
		 * @param {string} code The language.
		 * @return {void}
		 * @spec openspec/specs/announcement-texts-per-language/spec.md#requirement-the-primary-language-is-a-field-of-the-announcement-req-atl-003
		 */
		makePrimary(code) {
			const old = this.form.language
			for (const field of ['title', 'body']) {
				const value = this.form[field]
				if (typeof value === 'string' && value !== '') {
					this.form[field] = { [old]: value }
				}
			}
			this.form.language = code
			this.activeLanguage = code
		},

		/**
		 * Remove a language and its title and text, after the confirmation.
		 *
		 * @param {string} code The language.
		 * @return {void}
		 * @spec openspec/specs/announcements/spec.md
		 */
		removeLanguage(code) {
			const primary = this.form.language
			if (code !== primary) {
				this.form.title = setWidgetText(this.form.title, code, primary, '')
				this.form.body = setWidgetText(this.form.body, code, primary, '')
				this.languages = this.languages.filter(
					(language) => language !== code,
				)
			}
			this.activeLanguage = primary
			this.removingLanguage = null
		},

		n,
		t,

		/**
		 * Close on Cancel, Escape or the close button; with unsaved changes
		 * ask first whether to discard them (REQ-ANN-006).
		 *
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-29-admin-sections-one-pattern/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
		 */
		requestClose() {
			if (this.busy) {
				return
			}
			if (JSON.stringify(this.form) !== this.initialForm) {
				this.askDiscard = true
				return
			}
			this.$emit('close')
		},

		/**
		 * Save the announcement and publish it, or schedule it for its
		 * publish time, in one step (REQ-ANN-006).
		 *
		 * @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
		 * @spec openspec/changes/archive/2026-11-24-announcement-show-until/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
		 */
		async submit() {
			if (this.busy || this.titleMissing) {
				return
			}
			if (this.endTimeError !== '') {
				this.expiresTouched = true
				return
			}
			const problem = confirmBeforeProblem(
				this.form.publishAt,
				this.payload.confirmBefore,
				new Date(),
			)
			if (problem !== '') {
				this.error = problem
				return
			}
			await this.run(async () => {
				const saved = this.uuid
					? await announcementsApi.update(this.uuid, this.payload)
					: await announcementsApi.create(this.payload)
				this.uuid = saved.uuid
				const published = await announcementsApi.publish(this.uuid)
				this.$emit('published', published)
			})
		},

		/**
		 * Count the people the target groups reach; the preview keeps the
		 * last count when the server does not answer.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-authors-preview-before-publishing-req-ann-004
		 */
		async loadReach() {
			try {
				this.reach =
					(await announcementsApi.reach(this.form.targetGroups)) ?? 0
			} catch (error) {
				logger.error('Announcement reach failed:', error)
			}
		},

		/**
		 * Load the categories announcements already use, for the category picker.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/announcement-multiple-categories/specs/announcements/spec.md#requirement-an-announcement-has-several-categories-req-ann-020
		 */
		async loadCategories() {
			try {
				const data = await announcementsApi.list()
				const all = new Set(
					Array.isArray(data?.followedCategories)
						? data.followedCategories
						: [],
				)
				;(Array.isArray(data?.announcements)
					? data.announcements
					: []
				).forEach((item) =>
					announcementCategories(item).forEach((name) => all.add(name)),
				)
				this.knownCategories = [...all].filter(
					(name) => typeof name === 'string' && name !== '',
				)
			} catch (error) {
				logger.error('Announcement categories failed:', error)
			}
		},

		/**
		 * Load the groups the target group picker offers.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
		 */
		async loadGroups() {
			try {
				this.groups = (await announcementsApi.groups()) ?? []
			} catch (error) {
				logger.error('Announcement groups failed:', error)
			}
		},

		/**
		 * Search the people "Preview as" can pick, as the reader types.
		 *
		 * @param {string} query The typed text.
		 * @return {Promise<void>}
		 * @spec openspec/changes/engagement-announcements/tasks.md#task-8
		 */
		async searchPreviewAs(query) {
			const trimmed = String(query ?? '').trim()
			const seq = ++this.previewAsSeq
			this.previewAsLoading = true
			try {
				// The people the announcement reaches, not the share picker's
				// directory: sharing limits hid everyone on cloud (19 Dec 2026).
				const users = await announcementsApi.people(
					this.form.targetGroups,
					trimmed,
				)
				if (seq !== this.previewAsSeq) {
					return
				}
				this.previewAsOptions = (users ?? [])
					.filter((user) => user?.id)
					.map((user) => ({
						id: String(user.id),
						displayName: user.displayName || String(user.id),
					}))
			} catch (error) {
				logger.error('Preview as search failed:', error)
				this.previewAsOptions = []
			} finally {
				if (seq === this.previewAsSeq) {
					this.previewAsLoading = false
				}
			}
		},

		/**
		 * Take the picked person for "Preview as"; a new pick clears the
		 * previous answer.
		 *
		 * @param {{id: string, displayName: string}|null} option The picked person.
		 * @return {void}
		 * @spec openspec/changes/engagement-announcements/tasks.md#task-8
		 */
		pickPreviewAs(option) {
			this.previewAsOption = option ?? null
			this.previewAs = option?.id ?? ''
			this.previewAsAnswer = null
		},

		/** @spec openspec/changes/engagement-announcements/tasks.md#task-8 */
		async checkPreviewAs() {
			const user = this.previewAs.trim()
			await this.run(async () => {
				const { reachesUser } = await announcementsApi.reachFor(
					this.payload.targetGroups,
					user,
				)
				this.previewAsUser =
					this.previewAsOption?.id === user
						? this.previewAsOption.displayName || user
						: user
				this.previewAsAnswer = reachesUser === true
			})
		},

		/**
		 * Run one API step, showing the server's refusal.
		 *
		 * @param {Function} step The step.
		 * @return {Promise<void>}
		 */
		async run(step) {
			this.busy = true
			this.error = ''
			try {
				await step()
			} catch (error) {
				logger.error('Announcement editor step failed:', error)
				this.error =
					error?.response?.data?.message
					?? error?.response?.data?.error
					?? t('launchpad', 'Something went wrong')
			} finally {
				this.busy = false
			}
		},
	},
}
</script>

<style scoped>
/* Board LpEditAnnouncement: 960px wide, form left, preview right. The
   shell's board look sizes its frame from --cn-dialog-width. */
.announcement-dialog :deep(.modal-container) {
	--cn-dialog-width: 960px;
	width: 960px;
	max-width: calc(100vw - 32px);
}

.announcement-editor {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.announcement-editor__columns {
	display: grid;
	/* Board LpEditAnnouncement: the form takes the room, the preview column is 320 px. */
	grid-template-columns: minmax(0, 1fr) 320px;
	gap: 24px;
	align-items: start;
}

.announcement-editor__form,
.announcement-editor__preview {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.announcement-editor__preview {
	min-width: 0;
}

.announcement-editor__preview-title {
	margin: 0;
	font-size: 16px;
	font-weight: 700;
}

.announcement-editor__kinds {
	display: grid;
	grid-template-columns: 1fr 1fr;
	gap: 8px;
	margin: 0;
	padding: 0;
	border: 0;
}

.announcement-editor__kinds legend {
	margin-bottom: 4px;
}

.announcement-editor__kind {
	position: relative;
	display: flex;
	gap: 10px;
	align-items: flex-start;
	padding: 12px 14px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	background: var(--color-main-background);
	cursor: pointer;
}

/* Board LpEditAnnouncement: the chosen kind on a primary border and fill. */
.announcement-editor__kind--chosen {
	border-color: var(--color-primary-element);
	background: var(--color-primary-element-light);
}

.announcement-editor__kind:focus-within {
	outline: 2px solid var(--color-main-text);
	outline-offset: 2px;
}

.announcement-editor__kind-input {
	position: absolute;
	opacity: 0;
	pointer-events: none;
}

.announcement-editor__kind-radio {
	flex: none;
	box-sizing: border-box;
	width: 20px;
	height: 20px;
	margin-top: 2px;
	border: 2px solid var(--color-text-maxcontrast);
	border-radius: 50%;
	background: var(--color-main-background);
}

.announcement-editor__kind--chosen .announcement-editor__kind-radio {
	border-color: var(--color-primary-element);
	box-shadow: inset 0 0 0 3px var(--color-main-background);
	background: var(--color-primary-element);
}

.announcement-editor__kind-text {
	display: flex;
	flex-direction: column;
	gap: 2px;
	min-width: 0;
}

.announcement-editor__kind-label {
	font-size: 15px;
	font-weight: 600;
	line-height: 1.2;
}

.announcement-editor__kind-hint {
	font-size: 13px;
	font-weight: 400;
	line-height: 1.4;
	color: var(--color-text-maxcontrast);
}

.announcement-editor__times {
	display: grid;
	grid-template-columns: 1fr 1fr;
	gap: 8px;
}

.announcement-editor__label {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.announcement-editor__hint {
	margin: -8px 0 0;
	color: var(--color-text-maxcontrast);
}

.announcement-editor__preview .announcement-editor__hint {
	margin: 0;
}

.announcement-editor__preview-as {
	display: flex;
	align-items: flex-end;
	gap: 8px;
}

/* #3465: the field gives way in the narrow preview column, never the Check label. */
.announcement-editor__preview-as-field {
	flex: 1 1 auto;
	min-width: 0;
}

.announcement-editor__preview-as-check {
	flex-shrink: 0;
}

.announcement-editor__actions {
	display: flex;
	flex-wrap: wrap;
	justify-content: flex-end;
	gap: 8px;
	width: 100%;
}

.announcement-editor__publish-reason {
	align-self: center;
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.announcement-editor__actions-start {
	display: flex;
	gap: 8px;
	margin-inline-end: auto;
}

.announcement-editor__error {
	color: var(--color-error-text, var(--color-error));
}

.announcement-editor__field-error {
	margin: -4px 0 0;
	color: var(--color-error-text, var(--color-error));
}

.announcement-editor__label input.announcement-editor__input--invalid {
	border-color: var(--color-element-error, var(--color-error));
}

@media (max-width: 760px) {
	.announcement-editor__columns,
	.announcement-editor__times {
		grid-template-columns: 1fr;
	}
}
</style>
