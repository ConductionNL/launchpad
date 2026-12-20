<!--
  - SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<!-- Board LpSetup, in the wizard shell (CnWizardDialog): the kicker
     with the step count over the step's title, the five steps in a row,
     the step's body, and Skip step at the left of Cancel, Back and Next. -->
<template>
	<CnWizardDialog
		ref="wizard"
		look="board"
		:steps="steps"
		:dialogTitle="stepTitles[stepIndex]"
		:eyebrowContext="t('launchpad', 'Set up Launchpad')"
		:stepEyebrow="t('launchpad', '{context}, step {step} of {total}')"
		:validate="validateStep"
		:skipLabel="t('launchpad', 'Skip step')"
		:cancelLabel="t('launchpad', 'Cancel')"
		:backLabel="t('launchpad', 'Back')"
		:nextLabel="t('launchpad', 'Next')"
		:submitLabel="t('launchpad', 'Finish')"
		class="setup-wizard"
		data-test="setup-wizard"
		@stepChange="onStepChange"
		@submit="onFinish"
		@close="$emit('close')">
		<template #step-welcome>
			<p class="setup-wizard__text">
				{{
					t(
						'launchpad',
						'This setup sets the groups, the example dashboards and the roles, in five steps. Existing dashboards stay as they are.',
					)
				}}
			</p>
		</template>

		<!-- REQ-WIZ-004: the group priority order, the existing admin UI. -->
		<template #step-groups>
			<p class="setup-wizard__text">
				{{
					t(
						'launchpad',
						'Pick the order Nextcloud groups appear when Launchpad routes users to a workspace.',
					)
				}}
			</p>
			<!-- #3458: the step title is the heading; changes save at once. -->
			<p class="setup-wizard__hint" data-test="setup-wizard-groups-hint">
				{{ t('launchpad', 'Each change is saved straight away.') }}
			</p>
			<GroupPriorityOrder
				:initialActive="[]"
				hideHeading
				@saved="groupsSaved = true" />
		</template>

		<!-- REQ-WIZ-005: each card installs its sample on Load; Next installs nothing. -->
		<template #step-samples>
			<div data-test="wizard-samples-step">
				<WizardSampleCards @installed="onSampleInstalled" />
			</div>
		</template>

		<!-- REQ-WIZ-006: the chosen groups get the admin role on Next. -->
		<template #step-roles>
			<p class="setup-wizard__text">
				{{
					t(
						'launchpad',
						"Assign 'Dashboard Admin' role to a group to delegate Launchpad administration to group members.",
					)
				}}
			</p>
			<NcSelect
				v-model="roleSelection"
				:options="roleGroups"
				multiple
				:inputLabel="t('launchpad', 'Groups')"
				:placeholder="t('launchpad', 'No group')"
				:loading="roleGroupsLoading"
				data-test="setup-wizard-role-group" />
		</template>

		<!-- REQ-WIZ-012: the final step. -->
		<template #step-done>
			<!-- #3460: what this setup did, step by step. -->
			<ul class="setup-wizard__summary" data-test="setup-wizard-summary">
				<li v-for="line in summaryLines" :key="line">
					{{ line }}
				</li>
			</ul>
			<p class="setup-wizard__text">
				{{
					t(
						'launchpad',
						'Your setup is complete. Click Finish to save changes and dismiss the setup banner.',
					)
				}}
			</p>
		</template>
	</CnWizardDialog>
</template>

<script>
import { CnWizardDialog, NcSelect } from '@conduction/nextcloud-vue'
import GroupPriorityOrder from '../components/admin/GroupPriorityOrder.vue'
import WizardSampleCards from '../components/WizardSampleCards.vue'
import { api } from '../services/api.js'
import { logger } from '../utils/logger.js'

/** The five steps, in order (REQ-WIZ-012). */
const STEP_IDS = Object.freeze(['welcome', 'groups', 'samples', 'roles', 'done'])

/**
 * SetupWizardModal — the five-step first-run wizard (REQ-WIZ-012):
 * Welcome, Groups, Examples, Roles, Done.
 *
 * The shell owns navigation state; per-step bodies inline simple UI for
 * Welcome / Done and embed components for the group order and the sample
 * cards. The storage step was retired (decision 131) and the footer step
 * too: the footer is set on its own admin tab. Step 3's cards install a
 * sample on Load and Next installs nothing (REQ-WIZ-005); Step 4 gives the
 * the selected groups the admin role on Next.
 *
 * @spec openspec/changes/archive/2026-11-24-setup-five-steps-and-admin-tour/specs/setup-wizard/spec.md#requirement-req-wiz-012-multi-step-wizard-flow-with-5-steps
 */
export default {
	name: 'SetupWizardModal',

	components: {
		CnWizardDialog,
		GroupPriorityOrder,
		NcSelect,
		WizardSampleCards,
	},

	emits: ['close', 'completed'],

	/** @spec openspec/changes/archive/2026-11-24-setup-five-steps-and-admin-tour/specs/setup-wizard/spec.md#requirement-req-wiz-012-multi-step-wizard-flow-with-5-steps */
	data() {
		return {
			// The index of the step shown, as the wizard shell reports it.
			stepIndex: 0,
			completed: false,
			// Step 4: the group ids, and the ones chosen for the admin role.
			roleGroups: [],
			roleGroupsLoading: false,
			roleSelection: [],
			// #3460: the groups that already had the admin role when the step opened.
			existingRoleGroups: [],
			// #3460: what the steps did, for the summary on the last step.
			groupsSaved: false,
			samplesLoaded: [],
			roleAssigned: [],
		}
	},

	computed: {
		/**
		 * @return {string[]} Each step's title, shown under the kicker.
		 * @spec openspec/specs/setup-wizard/spec.md#requirement-req-wiz-012-multi-step-wizard-flow-with-5-steps
		 */
		stepTitles() {
			return [
				this.t('launchpad', 'Welcome'),
				this.t('launchpad', 'Group priority order'),
				this.t('launchpad', 'Sample dashboards'),
				this.t('launchpad', 'Admin roles'),
				this.t('launchpad', 'All set'),
			]
		},

		/**
		 * @return {string[]} The five steps as the row names them (LpSetup).
		 * @spec openspec/specs/setup-wizard/spec.md#requirement-req-wiz-012-multi-step-wizard-flow-with-5-steps
		 */
		stepLabels() {
			return [
				this.t('launchpad', 'Welcome'),
				this.t('launchpad', 'Groups'),
				this.t('launchpad', 'Samples'),
				this.t('launchpad', 'Roles'),
				this.t('launchpad', 'Done'),
			]
		},

		/**
		 * @return {string[]} One line per step that changes something (#3460).
		 * @spec openspec/specs/setup-wizard/spec.md#requirement-req-wiz-012-multi-step-wizard-flow-with-5-steps
		 */
		summaryLines() {
			return [
				this.groupsSaved
					? this.t('launchpad', 'Group order: changed.')
					: this.t('launchpad', 'Group order: not changed.'),
				this.t('launchpad', 'Samples loaded: {count}', {
					count: this.samplesLoaded.length,
				}),
				this.roleAssigned.length > 0
					? this.t('launchpad', 'Dashboard Admin role: {group}', {
							group: this.roleAssigned.join(', '),
						})
					: this.t('launchpad', 'Dashboard Admin role: no group given.'),
			]
		},

		/**
		 * @return {Array<{id: string, label: string, skippable: boolean}>} The five steps for the wizard shell; every step but the last can be skipped.
		 * @spec openspec/specs/setup-wizard/spec.md#requirement-req-wiz-012-multi-step-wizard-flow-with-5-steps
		 */
		steps() {
			return STEP_IDS.map((id, index) => ({
				id,
				label: this.stepLabels[index],
				skippable: index < STEP_IDS.length - 1,
			}))
		},
	},

	async mounted() {
		await this.loadState()
	},

	methods: {
		/** @spec openspec/specs/setup-wizard/spec.md */
		async loadState() {
			try {
				const { data } = await api.getSetupWizardState()
				if (data?.currentRecommendedStep && !data.complete) {
					const step = Math.max(
						1,
						Math.min(data.currentRecommendedStep, STEP_IDS.length),
					)
					if (step > 1) {
						this.$refs.wizard?.jumpTo(STEP_IDS[step - 1])
					}
				}
			} catch (error) {
				// REQ-WIZ-008: a failed state read MUST NOT block the wizard.
				// Default to Step 1.
				logger.warn('Failed to load wizard state', error)
			}
		},

		/**
		 * Keep track of the step shown, and load the groups when the roles step opens.
		 *
		 * @param {{stepId: string, stepIndex: number}} change The step now shown.
		 * @return {void}
		 * @spec openspec/specs/setup-wizard/spec.md#req-wiz-006
		 */
		onStepChange({ stepId, stepIndex }) {
			this.stepIndex = stepIndex
			if (stepId === 'roles') {
				this.loadRoleGroups()
			}
		},

		/**
		 * Next on the roles step gives the chosen groups the admin role first.
		 *
		 * @param {string} stepId The step Next was pressed on.
		 * @return {Promise<boolean|string>} True to move on, or the error to show.
		 * @spec openspec/specs/setup-wizard/spec.md#req-wiz-006
		 */
		async validateStep(stepId) {
			if (stepId !== 'roles' || this.roleSelection.length === 0) {
				return true
			}
			try {
				await this.assignRoleGroups()
				this.roleAssigned = [...this.roleSelection]
				return true
			} catch (error) {
				logger.error('Wizard step failed', error)
				return this.t(
					'launchpad',
					'The admin role could not be given to this group. Try again.',
				)
			}
		},

		/**
		 * Finish marks the setup complete and closes the wizard.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/setup-wizard/spec.md#requirement-req-wiz-012-multi-step-wizard-flow-with-5-steps
		 */
		async onFinish() {
			try {
				await api.completeSetupWizard()
				this.completed = true
				this.$emit('completed')
				this.$emit('close')
			} catch (error) {
				logger.error('Wizard step failed', error)
				this.$refs.wizard?.setError(
					this.t(
						'launchpad',
						'The setup could not be finished. Try again.',
					),
				)
			}
		},

		/**
		 * Load the Nextcloud groups Step 4 offers, once.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/setup-wizard/spec.md#req-wiz-006
		 */
		async loadRoleGroups() {
			if (this.roleGroups.length > 0 || this.roleGroupsLoading) {
				return
			}
			this.roleGroupsLoading = true
			try {
				let rolesRead = true
				const [groups, roles] = await Promise.all([
					api.getAdminGroups(),
					api.listAdminRoles().catch((error) => {
						logger.warn('Failed to load role assignments', error)
						rolesRead = false
						return { data: [] }
					}),
				])
				const data = groups?.data
				this.roleGroups = [
					...(data?.active || []),
					...(data?.inactive || []),
				]
				// #3460: show the groups that already have the admin role; with
				// none, default to the Nextcloud `admin` group (when the read worked).
				const existing = (Array.isArray(roles?.data) ? roles.data : [])
					.filter((row) => row?.role === 'admin' && row?.groupId)
					.map((row) => row.groupId)
				this.existingRoleGroups = [...new Set(existing)]
				if (this.roleSelection.length === 0) {
					if (this.existingRoleGroups.length > 0) {
						this.roleSelection = [...this.existingRoleGroups]
					} else if (rolesRead && this.roleGroups.includes('admin')) {
						this.roleSelection = ['admin']
					}
				}
			} catch (error) {
				logger.warn('Failed to load groups', error)
			} finally {
				this.roleGroupsLoading = false
			}
		},

		/**
		 * Remember a sample loaded on step 3, for the summary.
		 *
		 * @param {string} id The showcase id.
		 * @return {void}
		 * @spec openspec/specs/setup-wizard/spec.md#requirement-req-wiz-012-multi-step-wizard-flow-with-5-steps
		 */
		onSampleInstalled(id) {
			if (!this.samplesLoaded.includes(id)) {
				this.samplesLoaded = [...this.samplesLoaded, id]
			}
		},

		/**
		 * Give each selected group the admin role. A group that already has
		 * it is left as it is.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/setup-wizard/spec.md#req-wiz-006
		 */
		async assignRoleGroups() {
			for (const groupId of this.roleSelection) {
				if (this.existingRoleGroups.includes(groupId)) {
					continue
				}
				try {
					await api.assignAdminRoleToGroup(groupId)
				} catch (error) {
					if (error?.response?.status !== 409) {
						throw error
					}
				}
			}
		},
	},
}
</script>

<style scoped>
/* Board LpSetup. */
.setup-wizard__text {
	margin: 0 0 12px;
	font-size: 15px;
	line-height: 1.5;
}

.setup-wizard__hint {
	margin: 0 0 12px;
	color: var(--color-text-maxcontrast);
}

.setup-wizard__summary {
	margin: 0 0 12px;
	padding-inline-start: 20px;
	list-style: disc;
	line-height: 1.6;
}
</style>
