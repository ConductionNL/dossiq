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
	 * The inspector's collections, by id: each scoped by `assignedInspectorRef`,
	 * listable at trust `low`, with the fields an inspector reads.
	 *
	 * @var array<string, array{schema: string, label: string, fields: array<int, string>}>
	 */
	private const COLLECTIONS = [
		'inspectieRapporten' => [
			'schema' => 'inspectieRapport',
			'label' => 'Mijn inspecties',
			'fields' => [
				'case',
				'checklist',
				'inspectionDate',
				'location',
				'result',
				'failedItems',
				'remarks',
				'followUpRequired',
			],
		],
		'checklistRuns' => [
			'schema' => 'inspectionChecklistRun',
			'label' => 'Mijn checklists',
			'fields' => [
				'case',
				'template',
				'templateVersion',
				'startedAt',
				'completedAt',
				'submittedAt',
				'status',
				'overallResult',
				'followUpType',
				'syncState',
			],
		],
	];

	/**
	 * The fields an inspector's checklist submission may write.
	 *
	 * @var array<int, string>
	 */
	private const SUBMITTED_FIELDS = [
		'responses',
		'overallResult',
		'followUpType',
		'photos',
		'completedAt',
		'status',
	];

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
	 * reference — they have no Nextcloud account, so scoping is by the additive
	 * `assignedInspectorRef` (DEFAULT subjectRef), NOT the internal `inspector`
	 * NC-user-UID column. Two read collections, field-projected to the
	 * inspector's own result-level data (large/internal columns — the frozen
	 * `templateSnapshot`, raw per-item `responses`, `photos` blobs — are
	 * dropped):
	 *
	 *  - `inspectieRapporten` (`inspectieRapport`, scope `assignedInspectorRef`)
	 *    — the inspector's assigned/completed inspection reports.
	 *  - `checklistRuns` (`inspectionChecklistRun`, scope `assignedInspectorRef`)
	 *    — their checklist runs and lifecycle/result state.
	 *
	 * One write ships: `submitChecklistRun`. It is an UPDATE on a run the
	 * inspector is already assigned, not a create, and that is what removes the
	 * write-IDOR the submit was deferred over rather than guarding it. The old
	 * shape had the client send `case` and `template`, which the flat writer
	 * could not verify against the assignment; this one accepts neither. What
	 * arrives is the inspector's own answers, and the status is stamped by the
	 * server through `set`, so a run cannot be submitted as anything else.
	 *
	 * minTrust is `low` (Portaliq's password edge) pending an inspector identity
	 * broker.
	 *
	 * A run given to an external inspector is now an OpenRegister portal task
	 * (inspection-checklists-onto-task 4.3): it shows in their portal task
	 * list, and `completeChecklistTask` completes it. The two collections and
	 * `submitChecklistRun` stay until the run schemas retire (task 5).
	 *
	 * @return array<string, mixed> The inspector manifest.
	 *
	 * @spec openspec/changes/archive/2026-09-09-move-portals-to-portaliq/tasks.md#T1
	 */
	public function contribution(): array {
		$contribution = [
			'label' => PortalContributionProvider::INSPECTOR_GROUP,
			'collections' => $this->collections(),
			'actions' => [$this->submitAction(), ChecklistTaskAction::DEFINITION],
			'notifications' => [],
		];
		$contribution['pages'] = $this->pages->forCollections(
			collections: $contribution['collections'],
			actions: $contribution['actions'],
			group: PortalContributionProvider::INSPECTOR_GROUP
		);

		return $contribution;

	}//end contribution()

	/**
	 * The inspector's collections, scoped by `assignedInspectorRef` at trust `low`.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-09-09-move-portals-to-portaliq/tasks.md#T1
	 */
	private function collections(): array {
		$collections = [];
		foreach (self::COLLECTIONS as $id => $collection) {
			$collections[] = [
				'id' => $id,
				'register' => PortalContributionProvider::REGISTER,
				'schema' => $collection['schema'],
				'scopeField' => 'assignedInspectorRef',
				'label' => $collection['label'],
				'listable' => true,
				'minTrust' => 'low',
				'fields' => $collection['fields'],
			];
		}

		return $collections;

	}//end collections()

	/**
	 * The inspector's one write: submit a checklist run they are assigned.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-09-09-move-portals-to-portaliq/tasks.md#T1
	 */
	private function submitAction(): array {
		return [
			'id' => 'submitChecklistRun',
			'type' => 'update',
			'label' => 'Checklist indienen',
			'register' => PortalContributionProvider::REGISTER,
			'schema' => 'inspectionChecklistRun',
			'scopeField' => 'assignedInspectorRef',
			'minTrust' => 'low',
			'fields' => self::SUBMITTED_FIELDS,
			// The transition is the server's. `status` is whitelisted only
			// so this may write it; the value comes from here and never from
			// the request.
			'set' => ['status' => 'submitted'],
		];

	}//end submitAction()
}//end class
