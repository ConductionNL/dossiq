<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2

  The configuration one installed package shipped, on the admin tab the
  package declares (`package.json` `adminTab`): one card "Installed by
  <package> <version>" with a row per declared list (its count and the
  draft/published state of what it holds). Open unfolds the list's items,
  each opening the editor for that item where the app has one. Generic: the
  package declares the lists, the server reads what it installed from the
  shipped-set ledger. Board DqVthSettings, last card.

  @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
-->
<template>
	<div class="dq-package-tab" :data-testid="`package-tab-${pkg.id}`">
		<CnSettingsSection
			v-if="lists.length > 0"
			:id="`section-package-${pkg.id}`"
			:wide="true"
			:name="
				t('dossiq', 'Installed by {package} {version}', {
					package: pkg.title || pkg.id,
					version: pkg.version || '',
				})
			"
			:description="
				t(
					'dossiq',
					'What the package loaded here. Open shows the items, each with a link to its own editor.',
				)
			">
			<table class="dq-package-tab__table">
				<thead>
					<tr>
						<th scope="col">
							{{ t('dossiq', 'Item') }}
						</th>
						<th scope="col" class="dq-package-tab__count">
							{{ t('dossiq', 'Count') }}
						</th>
						<th scope="col">
							{{ t('dossiq', 'Current state') }}
						</th>
						<th scope="col">
							<span class="hidden-visually">{{
								t('dossiq', 'Actions')
							}}</span>
						</th>
					</tr>
				</thead>
				<tbody>
					<template v-for="list in lists" :key="list.name">
						<tr
							:id="`section-package-${pkg.id}-${list.name}`"
							class="dq-package-tab__row"
							:data-testid="`package-list-${list.name}`">
							<td class="dq-package-tab__label">
								{{ list.label }}
							</td>
							<td class="dq-package-tab__count">
								{{ list.items.length }}
							</td>
							<td class="dq-package-tab__state">
								{{ list.state }}
							</td>
							<td class="dq-package-tab__action">
								<NcButton
									v-if="list.items.length > 0"
									variant="secondary"
									size="small"
									:aria-expanded="String(isOpen(list.name))"
									:aria-controls="`package-items-${pkg.id}-${list.name}`"
									:data-testid="`package-open-${list.name}`"
									@click="toggle(list.name)">
									{{
										isOpen(list.name)
											? t('dossiq', 'Close')
											: t('dossiq', 'Open')
									}}
								</NcButton>
							</td>
						</tr>
						<tr
							v-if="list.items.length > 0 && isOpen(list.name)"
							:id="`package-items-${pkg.id}-${list.name}`"
							class="dq-package-tab__detail">
							<td colspan="4">
								<ul class="dq-package-tab__items">
									<li
										v-for="item in list.items"
										:key="item.id"
										class="dq-package-tab__item"
										:data-testid="`package-item-${list.name}`">
										<a v-if="item.url" :href="item.url">{{
											item.label
										}}</a>
										<span v-else>{{ item.label }}</span>
										<span
											v-if="item.status"
											class="dq-package-tab__status"
											>{{ item.status }}</span
										>
									</li>
								</ul>
							</td>
						</tr>
					</template>
				</tbody>
			</table>
		</CnSettingsSection>
	</div>
</template>

<script>
import { CnSettingsSection } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import {
	packageItemStatus,
	packageItemUrl,
	packageListLabel,
	packageListState,
} from '../../../utils/packageAdminTab.js'

export default {
	name: 'PackageAdminTab',

	components: {
		CnSettingsSection,
		NcButton,
	},

	props: {
		/**
		 * One installed package with a tab, as the server lists it:
		 * `{ id, title, version, lists: { <list>: [{ id, title, status }] } }`.
		 */
		pkg: {
			type: Object,
			required: true,
		},
	},

	data() {
		return {
			/** The lists whose items are unfolded, by name. */
			open: {},
		}
	},

	computed: {
		/**
		 * The declared lists, in declared order, with their rows ready to draw.
		 *
		 * @return {Array<{name: string, label: string, state: string, items: Array<object>}>} The lists.
		 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
		 */
		lists() {
			const lists =
				this.pkg?.lists && typeof this.pkg.lists === 'object'
					? this.pkg.lists
					: {}
			return Object.entries(lists).map(([name, rows]) => {
				const items = Array.isArray(rows) ? rows : []
				return {
					name,
					label: packageListLabel(name),
					state: packageListState(items),
					items: items.map((item) => ({
						id: String(item.id),
						label: item.title || String(item.id),
						status: packageItemStatus(item.status),
						url: packageItemUrl(name, item.id),
					})),
				}
			})
		},
	},

	methods: {
		t,

		/**
		 * Whether a list's items are unfolded.
		 *
		 * @param {string} name The list name.
		 * @return {boolean} True when open.
		 */
		isOpen(name) {
			return this.open[name] === true
		},

		/**
		 * Unfold or fold a list's items.
		 *
		 * @param {string} name The list name.
		 */
		toggle(name) {
			this.open = { ...this.open, [name]: !this.isOpen(name) }
		},
	},
}
</script>

<style scoped>
.dq-package-tab__table {
	width: 100%;
	border-collapse: collapse;
}

.dq-package-tab__table th {
	padding: calc(var(--default-grid-baseline, 4px) * 2.5)
		calc(var(--default-grid-baseline, 4px) * 3);
	text-align: start;
	font-weight: 600;
	color: var(--color-text-maxcontrast);
	background: var(--color-background-hover);
}

.dq-package-tab__table td {
	padding: calc(var(--default-grid-baseline, 4px) * 2.5)
		calc(var(--default-grid-baseline, 4px) * 3);
	border-top: 1px solid var(--color-border);
}

.dq-package-tab__table .dq-package-tab__count {
	text-align: end;
	font-variant-numeric: tabular-nums;
}

.dq-package-tab__label {
	font-weight: 500;
}

.dq-package-tab__state,
.dq-package-tab__status {
	color: var(--color-text-maxcontrast);
}

.dq-package-tab__table .dq-package-tab__action {
	padding-block: var(--default-grid-baseline, 4px);
	text-align: end;
}

.dq-package-tab__action :deep(.button-vue) {
	margin-inline-start: auto;
}

.dq-package-tab__table .dq-package-tab__detail td {
	border-top: 0;
	padding-top: 0;
}

.dq-package-tab__items {
	margin: 0;
	padding: 0;
	list-style: none;
}

.dq-package-tab__item {
	display: flex;
	gap: calc(var(--default-grid-baseline, 4px) * 2);
	align-items: baseline;
	padding-block: var(--default-grid-baseline, 4px);
}

.dq-package-tab__item a {
	color: var(--color-main-text);
	text-decoration: underline;
}
</style>
