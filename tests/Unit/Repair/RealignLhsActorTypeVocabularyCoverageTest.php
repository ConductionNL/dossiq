<?php

/**
 * RealignLhsActorTypeVocabulary failure-path tests.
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
 * @spec openspec/specs/lhs-decision-table/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Repair\RealignLhsActorTypeVocabulary;
use OCA\Dossiq\Service\SettingsService;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A realignment whose register read fails is logged and reported, not thrown.
 */
#[UsesClass(\OCA\Dossiq\Repair\Support\RunsUnderSystemIdentity::class)]
#[UsesClass(\OCA\Dossiq\Repair\Support\StoredValueRewriter::class)]
#[UsesClass(\OCA\Dossiq\Repair\Support\ValueRewrite::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[CoversClass(\OCA\Dossiq\Repair\RealignLhsActorTypeVocabulary::class)]
class RealignLhsActorTypeVocabularyCoverageTest extends TestCase {

	/**
	 * A failing search is logged as an error and warned on the output.
	 *
	 * @return void
	 */
	public function testFailingSearchIsReportedNotThrown(): void {
		$objectService = new class {
			/**
			 * @param string               $register The register.
			 * @param string               $schema   The schema.
			 * @param array<string, mixed> $filters  The filters.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters = []): array {
				throw new RuntimeException('register offline');
			}
		};

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())
			->method('error')
			->with('Dossiq: LHS actorType realignment failed', ['exception' => 'register offline']);
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())
			->method('warning')
			->with('Dossiq: LHS actorType realignment could not run: register offline');
		$output->expects($this->never())->method('info');

		(new RealignLhsActorTypeVocabulary(settingsService: $settings, logger: $logger))->run(output: $output);
	}//end testFailingSearchIsReportedNotThrown()
}//end class
