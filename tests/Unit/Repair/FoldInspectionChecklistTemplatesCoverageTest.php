<?php

/**
 * FoldInspectionChecklistTemplates unreadable register test.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/inspection-checklists-onto-task/specs/inspection-checklists/spec.md#requirement-inspection-checklist-schema
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Repair\FoldInspectionChecklistTemplates;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Schemas that cannot be read are skipped and logged, and nothing is folded.
 */
#[UsesClass(\OCA\Dossiq\Repair\ChecklistFoldRun::class)]
#[UsesClass(\OCA\Dossiq\Service\Inspection\InspectionTemplateMapper::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[CoversClass(\OCA\Dossiq\Repair\FoldInspectionChecklistTemplates::class)]
class FoldInspectionChecklistTemplatesCoverageTest extends TestCase {

	/**
	 * Every read refuses: each is logged with its cause, and the fold reports zero.
	 *
	 * @return void
	 */
	public function testUnreadableSchemasAreSkipped(): void {
		$objects = new class {
			/**
			 * Refuse every read.
			 *
			 * @param mixed ...$query The query.
			 *
			 * @return array
			 */
			public function searchObjectsBySlug(mixed ...$query): array {
				throw new RuntimeException('schema missing');
			}
		};
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnMap([['register', '', 'dossiq']]);

		$causes = [];
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->atLeastOnce())
			->method('info')
			->willReturnCallback(
				static function (string $message, array $context) use (&$causes): void {
					$causes[] = $context['exception'];
					TestCase::assertStringStartsWith('Checklist template fold: nothing read from ', $message);
				}
			);
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())
			->method('info')
			->with('Checklist template fold: 0 folded, 0 already folded, 0 left for a person to look at.');

		$step = new FoldInspectionChecklistTemplates(settingsService: $settings, logger: $logger);
		$this->assertSame(expected: 'Fold Dossiq inspection checklists into the one template schema', actual: $step->getName());
		$step->run(output: $output);

		$this->assertSame(expected: ['schema missing'], actual: array_values(array_unique($causes)));
	}//end testUnreadableSchemasAreSkipped()
}//end class
