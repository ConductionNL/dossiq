<?php

/**
 * What an external field inspector sees and does in the portal: their
 * inspection reports and checklist runs, and the submit of a run.
 *
 * Split from PortalContributionProvider, which hands the `inspector` audience
 * here.
 *
 * @category Portal
 * @package  OCA\Dossiq\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-09-09-move-portals-to-portaliq/tasks.md#T1
 */

declare(strict_types=1);

namespace OCA\Dossiq\Portal;

/**
 * The manifest of the `inspector` portal audience.
 *
 * @spec openspec/changes/archive/2026-09-09-move-portals-to-portaliq/tasks.md#T1
 */
final class InspectorPortalContribution {

	/**
	 * Constructor.
	 *
	 * @param PortalPages $pages Declares the pages of the collections and actions.
	 */
	public function __construct(
		private readonly PortalPages $pages,
	) {
	}//end __construct()

	/**
	 * Manifest for the `inspector` audience (an EXTERNAL field inspector).
	 *
	 * `subject.subjectRef` is the external inspector's pseudonymous portal
	 * reference: they have no Nextcloud account. A run given to an external
	 * inspector is an OpenRegister portal task (inspection-checklists-onto-task
	 * 4.3): it shows in their portal task list, and `completeChecklistTask`
	 * completes it. The report and run collections and `submitChecklistRun`
	 * went with the run schemas (task 5).
	 *
	 * minTrust is `low` (Portaliq's password edge) pending an inspector identity
	 * broker.
	 *
	 * @return array<string, mixed> The inspector manifest.
	 *
	 * @spec openspec/changes/archive/2026-09-09-move-portals-to-portaliq/tasks.md#T1
	 */
	public function contribution(): array {
		$contribution = [
			'label' => PortalContributionProvider::INSPECTOR_GROUP,
			'collections' => [],
			'actions' => [ChecklistTaskAction::DEFINITION],
			'notifications' => [],
		];
		$contribution['pages'] = $this->pages->forCollections(
			collections: $contribution['collections'],
			actions: $contribution['actions'],
			group: PortalContributionProvider::INSPECTOR_GROUP
		);

		return $contribution;

	}//end contribution()
}//end class
