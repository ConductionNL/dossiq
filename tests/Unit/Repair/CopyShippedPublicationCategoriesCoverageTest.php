<?php

/**
 * CopyShippedPublicationCategories name and failure tests.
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
 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md#requirement-a-decision-is-filed-under-its-decision-types-publication-category
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Repair\CopyShippedPublicationCategories;
use OCA\Dossiq\Service\SettingsService;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The repair step names itself, and a decision type that cannot be read is logged and skipped.
 */
#[UsesClass(\OCA\Dossiq\Service\Publication\PublicationCategory::class)]
#[CoversClass(\OCA\Dossiq\Repair\CopyShippedPublicationCategories::class)]
class CopyShippedPublicationCategoriesCoverageTest extends TestCase {

	/**
	 * The step over a register whose every read fails.
	 *
	 * @param LoggerInterface $logger  The logger.
	 * @param string          $fragDir The fragment directory.
	 *
	 * @return CopyShippedPublicationCategories The step.
	 */
	private function step(LoggerInterface $logger, string $fragDir): CopyShippedPublicationCategories {
		$failing = new class {
			/**
			 * Every read fails.
			 *
			 * @param mixed ...$args Ignored.
			 *
			 * @return never
			 */
			public function find(mixed ...$args): never {
				throw new RuntimeException('register offline');
			}
		};

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($failing);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => (['register' => 'dossiq', 'decision_type_schema' => 'decisionType'][$key] ?? $default)
		);

		return new CopyShippedPublicationCategories(settingsService: $settings, logger: $logger, fragmentDir: $fragDir);
	}//end step()

	/**
	 * The step's name says what it does.
	 *
	 * @return void
	 */
	public function testName(): void {
		self::assertSame(
			expected: 'Copy the shipped publication categories onto stored decision types',
			actual: $this->step(logger: $this->createMock(originalClassName: LoggerInterface::class), fragDir: '')->getName()
		);
	}//end testName()

	/**
	 * A failing read is logged per decision type and nothing is counted as copied.
	 *
	 * @return void
	 */
	public function testAFailingReadIsLoggedAndSkipped(): void {
		$dir = sys_get_temp_dir().'/dq-pubcat-'.bin2hex(random_bytes(4));
		mkdir($dir);
		$category = ['code' => 'infocat016', 'label' => 'Beschikkingen', 'uri' => 'https://identifier.overheid.nl/tooi/def/thes/kern/c_46a81018'];
		file_put_contents(
			$dir.'/10-a.json',
			json_encode(['components' => ['objects' => [['@self' => ['schema' => 'decisionType'], 'id' => 'dt-1', 'publicationCategory' => $category]]]])
		);

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'CopyShippedPublicationCategories: a decision type kept its row without a category',
			['decisionType' => 'dt-1', 'error' => 'register offline']
		);
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with('Copied the publication category onto 0 stored decision type(s).');

		try {
			$this->step(logger: $logger, fragDir: $dir)->run(output: $output);
		} finally {
			unlink($dir.'/10-a.json');
			rmdir($dir);
		}
	}//end testAFailingReadIsLoggedAndSkipped()
}//end class
