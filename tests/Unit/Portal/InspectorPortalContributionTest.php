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
 * The inspector's contribution: no record collections, the checklist task action, and the pages built over it.
 */
#[CoversClass(\OCA\Dossiq\Portal\InspectorPortalContribution::class)]
class InspectorPortalContributionTest extends TestCase {

	/**
	 * The contribution carries only the checklist task action, and asks the pages for exactly that.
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
		$this->assertSame([], $contribution['collections']);
		$this->assertSame([ChecklistTaskAction::DEFINITION], $contribution['actions']);
		$this->assertSame(
			[['group' => 'Inspecties', 'collections' => [], 'actions' => [ChecklistTaskAction::DEFINITION['id']]]],
			$contribution['pages']
		);
	}//end testTheContributionAndItsPages()

	/**
	 * No action or collection names a retired inspection schema.
	 *
	 * @return void
	 */
	public function testNoRetiredInspectionSchemaIsNamed(): void {
		$text = json_encode((new InspectorPortalContribution(pages: $this->createMock(PortalPages::class)))->contribution());

		foreach (['inspectieRapport', 'inspectionReport', 'inspectionChecklistRun', 'submitChecklistRun'] as $retired) {
			$this->assertStringNotContainsString($retired, (string) $text);
		}
	}//end testNoRetiredInspectionSchemaIsNamed()
}//end class
