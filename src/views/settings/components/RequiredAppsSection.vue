<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2

  The Required apps section under the connections on the Integrations page
  (REQ-ADMIN-021, dossiq#2452): the apps dossiq declares, through the shared
  CnLeafDependencySettings, which lists only the ones this instance is missing
  and offers to install or enable each. The list is the one the admin tab's
  dependency list reads (lib/Settings/DependencyApps.php), declared in the
  page's widget props; DependencyAppsManifestTest keeps the two the same.

  @spec openspec/specs/admin-settings/spec.md#requirement-the-page-shows-which-apps-the-connections-need-req-admin-021
-->
<template>
	<CnLeafDependencySettings
		class="required-apps-section"
		data-testid="required-apps-section"
		:dependencies="dependencies"
		:sectionName="t('dossiq', 'Required apps')"
		:sectionDescription="
			t(
				'dossiq',
				'The apps the connections on this page need, and the apps dossiq works with. Only the ones this instance is missing are listed.',
			)
		" />
</template>

<script>
import { CnLeafDependencySettings } from '@conduction/nextcloud-vue'

export default {
	name: 'RequiredAppsSection',

	components: { CnLeafDependencySettings },

	props: {
		/**
		 * The declared apps: `{ id, name, required }` each.
		 */
		dependencies: {
			type: Array,
			default: () => [],
		},
	},
}
</script>
