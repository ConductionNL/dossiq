<?php

/**
 * ReadsAsServiceAccount characterisation.
 *
 * Pins the guarded read the service-account jobs share: a read answers what the
 * object service found, and a failed read is logged at the asked level with its
 * own words before the error and answers null.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\BackgroundJob;

use OCA\Dossiq\BackgroundJob\ReadsAsServiceAccount;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The read plumbing shared by the service-account jobs.
 *
 * @covers \OCA\Dossiq\BackgroundJob\ReadsAsServiceAccount
 * @uses \OCA\Dossiq\BackgroundJob\OpenRegisterObjects
 * @uses \OCA\Dossiq\Service\Support\CastArray
 * @uses \OCA\Dossiq\Service\Support\ObjectSearch
 */
class ReadsAsServiceAccountTest extends TestCase {

	/**
	 * A read answers what the object service found.
	 *
	 * @return void
	 */
	public function testAReadAnswersTheFoundObjects(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$found = $this->reader(logger: $logger)->read(objectService: $this->service(answer: [['id' => 'a']]), level: 'warning');

		self::assertSame([['id' => 'a']], $found);
	}//end testAReadAnswersTheFoundObjects()

	/**
	 * A failed read is logged at the asked level, with the error, and answers null.
	 *
	 * @return void
	 */
	public function testAFailedReadIsLoggedAtTheAskedLevelAndAnswersNull(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Nothing read: index down',
			['app' => 'dossiq']
		);
		$logger->expects($this->never())->method('warning');

		$found = $this->reader(logger: $logger)->read(objectService: $this->service(answer: new RuntimeException('index down')), level: 'error');

		self::assertNull($found);
	}//end testAFailedReadIsLoggedAtTheAskedLevelAndAnswersNull()

	/**
	 * The accessor hands out OpenRegister for the using job's app manager and settings.
	 *
	 * @return void
	 */
	public function testTheAccessorBuildsOpenRegisterObjects(): void {
		$reader = $this->reader(logger: $this->createMock(LoggerInterface::class));

		self::assertNull($reader->objectService());
	}//end testTheAccessorBuildsOpenRegisterObjects()

	/**
	 * An object service whose search answers the given objects, or throws the given error.
	 *
	 * @param array<int, mixed>|RuntimeException $answer What the search answers or throws.
	 *
	 * @return object
	 */
	private function service(array|RuntimeException $answer): object {
		return new class ($answer) {
			/**
			 * @param array<int, mixed>|RuntimeException $answer What the search answers or throws.
			 */
			public function __construct(private array|RuntimeException $answer) {
			}

			/**
			 * @param string               $register The register.
			 * @param string               $schema   The schema.
			 * @param array<string, mixed> $filters  The filters.
			 *
			 * @return array<int, mixed>
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters = []): array {
				if ($this->answer instanceof RuntimeException) {
					throw $this->answer;
				}

				return $this->answer;
			}
		};
	}//end service()

	/**
	 * A class that uses the trait the way a job does.
	 *
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return object
	 */
	private function reader(LoggerInterface $logger): object {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn([]);

		return new class ($appManager, $this->createMock(SettingsServiceInterface::class), $logger) {
			use ReadsAsServiceAccount;

			/**
			 * @param IAppManager              $appManager      The app manager.
			 * @param SettingsServiceInterface $settingsService The settings.
			 * @param LoggerInterface          $logger          The logger.
			 */
			public function __construct(
				private readonly IAppManager $appManager,
				private readonly SettingsServiceInterface $settingsService,
				private readonly LoggerInterface $logger,
			) {
			}

			/**
			 * @param object $objectService The object service.
			 * @param string $level         The level.
			 *
			 * @return array<int, mixed>|null
			 */
			public function read(object $objectService, string $level): ?array {
				return $this->readOrLog(objectService: $objectService, register: 'reg', schema: 'sch', filters: [], failure: 'Nothing read', level: $level);
			}

			/**
			 * @return object|null
			 */
			public function objectService(): ?object {
				return $this->objects()->objectService();
			}
		};
	}//end reader()
}//end class
