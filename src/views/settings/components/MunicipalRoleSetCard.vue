<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - The shipped municipal role set on the Advanced tab (board DqAdminAdvanced,
  - card 'Rolset van de gemeente'): the six roles with how many grants each
  - holds, whether the set is dormant or in use, who took it into use and
  - when, and the one act that adopts it or puts it back to dormant. An undo
  - the server refuses names the role that is still in use and its grants.
  - Rendered inside AdminRoot's CnSettingsSection, so it has no section of its
  - own.
  -
  - @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
  -
  - @visual exclude Admin-only card whose rows come from a live OpenRegister register; the state derivation and both acts are unit-tested in tests/vitest/municipalRoleSetCard.spec.js.
-->
<template>
	<div class="dq-role-set" data-testid="dossiq-role-set">
		<p
			v-if="loadError"
			class="dq-role-set__error"
			data-testid="dossiq-role-set-load-error">
			{{ loadError }}
		</p>

		<template v-else-if="offer">
			<table class="dq-role-set__table" data-testid="dossiq-role-set-table">
				<thead>
					<tr>
						<th scope="col">
							{{ t('dossiq', 'Role') }}
						</th>
						<th scope="col">
							{{ t('dossiq', 'Grants') }}
						</th>
						<th scope="col">
							<span class="hidden-visually">{{
								t('dossiq', 'State')
							}}</span>
						</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="role in offer.roles" :key="role.id || role.name">
						<th scope="row">
							{{ role.name }}
						</th>
						<td :data-testid="'dossiq-role-set-grants-' + role.name">
							{{ grantsLabel(role) }}
						</td>
						<td>
							<span
								class="cn-status-badge"
								:class="
									'cn-status-badge--'
									+ (role.dormant ? 'default' : 'success')
								">
								{{
									role.dormant
										? t('dossiq', 'Dormant')
										: t('dossiq', 'In use')
								}}
							</span>
						</td>
					</tr>
				</tbody>
			</table>

			<p class="dq-role-set__note" data-testid="dossiq-role-set-note">
				{{ stateNote }}
			</p>

			<div class="dq-role-set__actions">
				<NcButton
					v-if="offer.adopted"
					:disabled="busy"
					data-testid="dossiq-role-set-undo"
					@click="undo">
					{{ t('dossiq', 'Undo') }}
				</NcButton>
				<NcButton
					v-else
					variant="primary"
					:disabled="busy"
					data-testid="dossiq-role-set-adopt"
					@click="adopt">
					{{ t('dossiq', 'Take into use') }}
				</NcButton>
			</div>

			<NcNoteCard
				v-if="refusal"
				type="error"
				data-testid="dossiq-role-set-refusal">
				{{ refusal }}
			</NcNoteCard>
		</template>
	</div>
</template>

<script>
import { showSuccess } from '@nextcloud/dialogs'
import { getCanonicalLocale, translate as t } from '@nextcloud/l10n'
import { NcButton, NcNoteCard } from '@nextcloud/vue'
import {
	adoptRoleSet,
	readRoleSet,
	undoRoleSet,
} from '../../../services/starterApi.js'

/**
 * The adoption date as the board writes it: '3 okt 2026'.
 *
 * @param {string} iso The adoption timestamp.
 * @return {string} The date, or '' when there is none or it does not parse.
 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
 */
export function adoptionDate(iso) {
	if (!iso) {
		return ''
	}
	const date = new Date(iso)
	if (Number.isNaN(date.getTime())) {
		return ''
	}
	return date
		.toLocaleDateString(getCanonicalLocale(), {
			day: 'numeric',
			month: 'short',
			year: 'numeric',
		})
		.replace('.', '')
}

export default {
	name: 'MunicipalRoleSetCard',
	components: { NcButton, NcNoteCard },

	data() {
		return {
			offer: null,
			loadError: '',
			refusal: '',
			busy: false,
		}
	},

	computed: {
		/**
		 * Who took the set into use and when, or that it is dormant.
		 *
		 * @return {string} The sentence under the table.
		 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
		 */
		stateNote() {
			if (!this.offer?.adopted) {
				return t(
					'dossiq',
					'Dormant. Nobody can be given one of these roles until an administrator takes the set into use.',
				)
			}
			const name = this.offer.adoptedByName || this.offer.adoptedBy
			const date = adoptionDate(this.offer.adoptedAt)
			if (name && date) {
				return t(
					'dossiq',
					'Taken into use by {name} on {date}. Undoing puts the set back to dormant.',
					{ name, date },
				)
			}
			return t('dossiq', 'In use. Undoing puts the set back to dormant.')
		},
	},

	mounted() {
		this.load()
	},

	methods: {
		t,

		/**
		 * Read the offer from the server.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
		 */
		async load() {
			try {
				this.offer = await readRoleSet()
				this.loadError = ''
			} catch {
				this.offer = null
				this.loadError = t(
					'dossiq',
					'The role set could not be read: OpenRegister did not answer.',
				)
			}
		},

		/**
		 * A role's grant count, or a dash when it could not be read.
		 *
		 * @param {object} role The role from the offer.
		 * @return {string} The cell text.
		 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
		 */
		grantsLabel(role) {
			return Number.isInteger(role.grants) ? String(role.grants) : '—'
		},

		/**
		 * Take the set into use, then read it again.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
		 */
		async adopt() {
			await this.act(adoptRoleSet, t('dossiq', 'The role set is in use.'))
		},

		/**
		 * Put the set back to dormant, then read it again.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
		 */
		async undo() {
			await this.act(
				undoRoleSet,
				t('dossiq', 'The role set is dormant again.'),
			)
		},

		/**
		 * Run one act; a refusal stays on the card, naming why.
		 *
		 * @param {() => Promise<object>} call The API call.
		 * @param {string} done What to say when it worked.
		 * @return {Promise<void>}
		 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
		 */
		async act(call, done) {
			this.busy = true
			this.refusal = ''
			try {
				await call()
				showSuccess(done)
			} catch (error) {
				this.refusal = this.refusalText(error?.response?.data)
			} finally {
				this.busy = false
			}
			await this.load()
		},

		/**
		 * The sentence for a refused act, naming the role in use and its grants.
		 *
		 * @param {object|undefined} answer What the server answered.
		 * @return {string} The refusal.
		 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
		 */
		refusalText(answer) {
			if (answer?.reason === 'role_in_use' && answer.roleInUse) {
				const role = (this.offer?.roles ?? []).find(
					(r) => r.name === answer.roleInUse,
				)
				if (Number.isInteger(role?.grants) && role.grants > 0) {
					return t(
						'dossiq',
						'Undo refused: the role {role} is in use ({count} grants). Remove those grants first.',
						{ role: answer.roleInUse, count: role.grants },
					)
				}
				return t(
					'dossiq',
					'Undo refused: the role {role} is in use. Remove its grants first.',
					{ role: answer.roleInUse },
				)
			}
			if (answer?.reason === 'already_adopted') {
				return t('dossiq', 'The role set is already in use.')
			}
			return t('dossiq', 'That did not work: OpenRegister did not save it.')
		},
	},
}
</script>

<style scoped>
.dq-role-set__table {
	width: 100%;
	border-collapse: collapse;
}

.dq-role-set__table th,
.dq-role-set__table td {
	padding: 8px 12px;
	border-bottom: 1px solid var(--color-border);
	text-align: start;
	font-weight: normal;
}

.dq-role-set__table thead th {
	color: var(--color-text-maxcontrast);
}

.dq-role-set__note {
	margin: 12px 0;
	color: var(--color-text-maxcontrast);
}

.dq-role-set__error {
	color: var(--color-error-text);
}
</style>
