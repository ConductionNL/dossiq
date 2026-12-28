<?php

/**
 * ConsentWithdrawal write-failure coverage tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Consent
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
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Consent;

use DateTimeImmutable;
use OCA\Dossiq\Service\Consent\ConsentWithdrawal;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A withdrawal whose write OpenRegister refuses or fails.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Consent\ConsentWithdrawal::class)]
#[UsesClass(\OCA\Dossiq\Service\Custody\DossierRegister::class)]
class ConsentWithdrawalCoverageTest extends TestCase {

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * A withdrawal over a store that reads consent k1 of case-1 and fails every write.
	 *
	 * @param Throwable $failure What the write throws.
	 *
	 * @return ConsentWithdrawal
	 */
	private function withdrawal(Throwable $failure): ConsentWithdrawal {
		$store = new class($failure) {
			/**
			 * Constructor.
			 *
			 * @param Throwable $failure What the write throws.
			 */
			public function __construct(private Throwable $failure) {
			}//end __construct()

			/**
			 * Find the consent.
			 *
			 * @param string                 $id      The id.
			 * @param ObjectFindOptions|null $options Ignored.
			 *
			 * @return array<string, mixed>
			 */
			public function find(string $id, ?ObjectFindOptions $options = null): array {
				return ['id' => $id, 'caseId' => 'case-1'];
			}//end find()

			/**
			 * Fail the write.
			 *
			 * @param ObjectPatch $patch The patch.
			 *
			 * @return array<string, mixed>
			 */
			public function patchObject(ObjectPatch $patch): array {
				throw $this->failure;
			}//end patchObject()
		};

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => (['register' => 'dossiq', 'consent_schema' => 'toestemming'][$key] ?? $default)
		);

		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);

		return new ConsentWithdrawal(settingsService: $settings, logger: $this->logger);
	}//end withdrawal()

	/**
	 * A write refused with 403 answers FORBIDDEN without logging.
	 *
	 * @return void
	 */
	public function testRefusedWriteIsForbidden(): void {
		$service = $this->withdrawal(failure: new RuntimeException('Access denied', 403));
		$this->logger->expects($this->never())->method('error');

		$result = $service->withdraw(caseId: 'case-1', consentId: 'k1', userId: 'pieter', today: new DateTimeImmutable('2026-11-29'));

		$this->assertSame(expected: ['outcome' => ConsentWithdrawal::FORBIDDEN, 'consent' => null], actual: $result);
	}//end testRefusedWriteIsForbidden()

	/**
	 * A write failing for another reason is logged with the consent and user, and rethrown.
	 *
	 * @return void
	 */
	public function testFailedWriteIsLoggedAndRethrown(): void {
		$failure = new RuntimeException('Database gone');
		$service = $this->withdrawal(failure: $failure);
		$this->logger->expects($this->once())->method('error')->with(
			'Dossiq: a consent could not be withdrawn',
			['consentId' => 'k1', 'userId' => 'pieter', 'exception' => 'Database gone']
		);

		try {
			$service->withdraw(caseId: 'case-1', consentId: 'k1', userId: 'pieter', today: new DateTimeImmutable('2026-11-29'));
			$this->fail(message: 'The write failure should propagate.');
		} catch (RuntimeException $e) {
			$this->assertSame(expected: $failure, actual: $e);
		}
	}//end testFailedWriteIsLoggedAndRethrown()
}//end class
