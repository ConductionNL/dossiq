<?php

/**
 * RepointFieldInspectionTemplates name and unreadable-schema tests.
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
 * @spec openspec/specs/mobiel-inspectie-offline/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Repair\RepointFieldInspectionTemplates;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A template without an id is ignored, and a schema that cannot be read repoints nothing.
 */
#[CoversClass(\OCA\Dossiq\Repair\RepointFieldInspectionTemplates::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class RepointFieldInspectionTemplatesCoverageTest extends TestCase {

	/**
	 * The step's name says what it does.
	 *
	 * @return void
	 */
	public function testName(): void {
		$step = new RepointFieldInspectionTemplates(
			settingsService: $this->createMock(originalClassName: SettingsServiceInterface::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		self::assertSame(expected: 'Point Dossiq planned field inspections at their checklist template', actual: $step->getName());
	}//end testName()

	/**
	 * Templates without an id are skipped; an unreadable inspection schema is logged and repoints nothing.
	 *
	 * @return void
	 */
	public function testAnUnreadableSchemaRepointsNothing(): void {
		$objects = new class {
			/**
			 * The templates read fine; the planned inspections do not.
			 *
			 * @param string               $register      The register.
			 * @param string               $schema        The schema.
			 * @param array<string, mixed> $filters       The filters.
			 * @param boolean              $_rbac         Ignored.
			 * @param boolean              $_multitenancy Ignored.
			 *
			 * @return array<int, array<string, mixed>> The rows.
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters, bool $_rbac = true, bool $_multitenancy = true): array {
				if ($schema === 'fieldInspection') {
					throw new RuntimeException('schema missing');
				}

				return [['legacyRef' => 'inspectieChecklist/old']];
			}
		};
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnMap([['register', 'dossiq']]);

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('info')
			->with('Field inspection repoint: nothing read from fieldInspection', ['exception' => 'schema missing']);
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')
			->with('Field inspection repoint: 0 repointed, 0 already on a template, 0 left for a person to look at.');

		(new RepointFieldInspectionTemplates(settingsService: $settings, logger: $logger))->run(output: $output);
	}//end testAnUnreadableSchemaRepointsNothing()
}//end class
