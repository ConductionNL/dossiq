<?php

/**
 * Unit tests for InspectorPortalContribution: what an inspector sees and does in the portal.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Portal\ChecklistTaskAction;
use OCA\Dossiq\Portal\InspectorPortalContribution;
use OCA\Dossiq\Portal\PortalPages;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The inspector's two collections, scoped to the assigned inspector, the submit action, and the pages built over them.
 */
#[CoversClass(\OCA\Dossiq\Portal\InspectorPortalContribution::class)]
class InspectorPortalContributionTest extends TestCase {

	/**
	 * The contribution carries both collections and both actions, and asks the pages for exactly those.
	 *
	 * @return void
	 */
	public function testTheContributionAndItsPages(): void {
		$pages = $this->createMock(PortalPages::class);
		$pages->expects($this->once())->method('forCollections')->willReturnCallback(
			static fn (array $collections, array $actions, string $group): array => [['group' => $group, 'collections' => array_column($collections, 'id'), 'actions' => array_column($actions, 'id')]]
		);

		$contribution = (new InspectorPortalContribution(pages: $pages))->contribution();

		$this->assertSame('Inspecties', $contribution['label']);
		$this->assertSame([], $contribution['notifications']);
		$this->assertSame(['inspectieRapporten', 'checklistRuns'], array_column($contribution['collections'], 'id'));
		$this->assertSame(ChecklistTaskAction::DEFINITION, $contribution['actions'][1]);
		$this->assertSame(
			[['group' => 'Inspecties', 'collections' => ['inspectieRapporten', 'checklistRuns'], 'actions' => ['submitChecklistRun', ChecklistTaskAction::DEFINITION['id']]]],
			$contribution['pages']
		);
	}//end testTheContributionAndItsPages()

	/**
	 * Every collection is the dossiq register's, listable at low trust, and shows only the assigned inspector's rows.
	 *
	 * @return void
	 */
	public function testTheCollectionsAreTheAssignedInspectors(): void {
		$collections = (new InspectorPortalContribution(pages: $this->createMock(PortalPages::class)))->contribution()['collections'];

		$this->assertSame(
			[
				'id' => 'inspectieRapporten',
				'register' => 'dossiq',
				'schema' => 'inspectionReport',
				'scopeField' => 'assignedInspectorRef',
				'label' => 'Mijn inspecties',
				'listable' => true,
				'minTrust' => 'low',
				'fields' => ['case', 'checklist', 'inspectionDate', 'location', 'result', 'failedItems', 'remarks', 'followUpRequired'],
			],
			$collections[0]
		);
		$this->assertSame(['inspectionChecklistRun', 'Mijn checklists', 'assignedInspectorRef'], [$collections[1]['schema'], $collections[1]['label'], $collections[1]['scopeField']]);
		$this->assertContains('syncState', $collections[1]['fields']);
	}//end testTheCollectionsAreTheAssignedInspectors()

	/**
	 * Submitting a checklist run updates only the answer fields of the inspector's own run and marks it submitted.
	 *
	 * @return void
	 */
	public function testSubmittingAChecklistRun(): void {
		$submit = (new InspectorPortalContribution(pages: $this->createMock(PortalPages::class)))->contribution()['actions'][0];

		$this->assertSame(
			[
				'id' => 'submitChecklistRun',
				'type' => 'update',
				'label' => 'Checklist indienen',
				'register' => 'dossiq',
				'schema' => 'inspectionChecklistRun',
				'scopeField' => 'assignedInspectorRef',
				'minTrust' => 'low',
				'fields' => ['responses', 'overallResult', 'followUpType', 'photos', 'completedAt', 'status'],
				'set' => ['status' => 'submitted'],
			],
			$submit
		);
	}//end testSubmittingAChecklistRun()
}//end class
