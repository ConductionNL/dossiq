<?php

/**
 * DecisionDocumentRepository refused-save tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\DecisionDocument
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
 * @spec openspec/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\DecisionDocument;

use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentRepository;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\FrozenDecisionRefusal::class)]
#[CoversClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentRepository::class)]
class DecisionDocumentRepositoryCoverageTest extends TestCase {

	/**
	 * The repository over an object service whose save throws the given refusal.
	 *
	 * @param Throwable $refusal The refusal.
	 *
	 * @return DecisionDocumentRepository The repository.
	 */
	private function repositoryRefusing(Throwable $refusal): DecisionDocumentRepository {
		$objects = new class($refusal) {
			/**
			 * Constructor.
			 *
			 * @param Throwable $refusal The refusal.
			 */
			public function __construct(private readonly Throwable $refusal) {
			}//end __construct()

			/**
			 * Refuses.
			 *
			 * @param array<string, mixed> $object  The object.
			 * @param ObjectSaveOptions    $options The options.
			 *
			 * @return array<string, mixed> Never.
			 */
			public function saveObject(array $object, ObjectSaveOptions $options): array {
				throw $this->refusal;
			}//end saveObject()
		};
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => (['register' => 'dossiq', 'beschikking_schema' => 'beschikking'][$key] ?? $default)
		);

		return new DecisionDocumentRepository(settingsService: $settings, logger: $this->createMock(originalClassName: LoggerInterface::class));
	}//end repositoryRefusing()

	/**
	 * The register's freeze refusal reaches the caller as `immutable`.
	 *
	 * @return void
	 */
	public function testFreezeRefusalBecomesImmutable(): void {
		$freeze = new HookStoppedException('frozen', ['code' => 'state-field-read-only']);

		try {
			$this->repositoryRefusing(refusal: $freeze)->save(decision: ['status' => 'getekend']);
			$this->fail(message: 'Expected a refusal.');
		} catch (RuntimeException $e) {
			$this->assertSame(expected: 'immutable', actual: $e->getMessage());
			$this->assertSame(expected: $freeze, actual: $e->getPrevious());
		}
	}//end testFreezeRefusalBecomesImmutable()

	/**
	 * Any other failure is rethrown unchanged.
	 *
	 * @return void
	 */
	public function testOtherFailureIsRethrown(): void {
		$failure = new HookStoppedException('other', ['code' => 'something-else']);

		try {
			$this->repositoryRefusing(refusal: $failure)->save(decision: ['status' => 'concept']);
			$this->fail(message: 'Expected the failure.');
		} catch (HookStoppedException $e) {
			$this->assertSame(expected: $failure, actual: $e);
		}
	}//end testOtherFailureIsRethrown()
}//end class
