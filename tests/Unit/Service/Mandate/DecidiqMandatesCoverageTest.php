<?php

/**
 * DecidiqMandates failure and malformed-answer tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Mandate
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
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Mandate;

require_once __DIR__ . '/../../../Stubs/Decidiq/Service/AuthorityUse.php';

use OCA\Dossiq\Service\Mandate\DecidiqMandates;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A decidiq that throws or answers malformed rows is read as no answer, and logged.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Mandate\DecidiqMandates::class)]
#[UsesClass(\OCA\Dossiq\Support\FleetAppId::class)]
class DecidiqMandatesCoverageTest extends TestCase {

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The mandates over a container answering decidiq's `$services` by relative name.
	 *
	 * @param array<string, object> $services The services.
	 *
	 * @return DecidiqMandates
	 */
	private function mandates(array $services): DecidiqMandates {
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($services): object {
				foreach ($services as $relative => $service) {
					if ($id === 'OCA\\Decidiq\\Service\\' . $relative) {
						return $service;
					}
				}

				throw new RuntimeException('not registered: ' . $id);
			}
		);

		return new DecidiqMandates(container: $container, logger: $this->logger);
	}//end mandates()

	/**
	 * A use log whose calls answer `$rows`, or throw when it is null.
	 *
	 * @param mixed $rows The answer.
	 *
	 * @return object
	 */
	private function useLog(mixed $rows): object {
		return new class($rows) {
			/**
			 * Constructor.
			 *
			 * @param mixed $rows The answer.
			 */
			public function __construct(private readonly mixed $rows) {
			}

			/**
			 * Record a use.
			 *
			 * @param object $use The use.
			 *
			 * @return mixed
			 */
			public function record(object $use): mixed {
				return $this->answer();
			}

			/**
			 * The uses of a case.
			 *
			 * @param string $caseId The case.
			 *
			 * @return mixed
			 */
			public function usesOf(string $caseId): mixed {
				return $this->answer();
			}

			/**
			 * The answer, or a throw.
			 *
			 * @return mixed
			 */
			private function answer(): mixed {
				if ($this->rows === null) {
					throw new RuntimeException('register down');
				}

				return $this->rows;
			}
		};
	}//end useLog()

	/**
	 * Rows that are not authorities are skipped, and a ceiling that is not a number is no ceiling.
	 *
	 * @return void
	 */
	public function testMalformedAuthoritiesAreSkippedAndCeilingsDropped(): void {
		$holders = new class {
			/**
			 * The held authorities.
			 *
			 * @param string $actor The actor.
			 *
			 * @return array<string, mixed>
			 */
			public function heldBy(string $actor): array {
				return [
					'readable' => true,
					'authorities' => ['junk', ['allocation' => 'a-2', 'acts' => ['pay', 7], 'financialCeiling' => 'unlimited']],
				];
			}
		};

		$held = $this->mandates(services: ['AuthorityHolders' => $holders])->heldBy(actor: 'pieter');

		$this->assertSame(
			expected: [['allocation' => 'a-2', 'acts' => ['pay'], 'ceilingCents' => null, 'validTo' => null, 'delegateGroup' => null]],
			actual: $held
		);
	}//end testMalformedAuthoritiesAreSkippedAndCeilingsDropped()

	/**
	 * A record that throws is not recorded, and the failure is logged with its question.
	 *
	 * @return void
	 */
	public function testAThrowingRecordIsNotRecorded(): void {
		$mandates = $this->mandates(services: ['AuthorityUseLog' => $this->useLog(rows: null)]);
		$this->logger->expects($this->once())
			->method('warning')
			->with("Dossiq could not ask decidiq's mandate register: register down", ['app' => 'dossiq', 'question' => 'record']);

		$this->assertFalse(condition: $mandates->recordUse(actor: 'pieter', act: 'pay', caseId: 'case-1', amountCents: 1250));
	}//end testAThrowingRecordIsNotRecorded()

	/**
	 * Uses that throw, or are not a list, are no answer; a keyed list comes back as a list.
	 *
	 * @return void
	 */
	public function testUsesOfReadsOnlyAList(): void {
		$throwing = $this->mandates(services: ['AuthorityUseLog' => $this->useLog(rows: null)]);
		$this->logger->expects($this->once())
			->method('warning')
			->with("Dossiq could not ask decidiq's mandate register: register down", ['app' => 'dossiq', 'question' => 'usesOf']);
		$this->assertNull(actual: $throwing->usesOf(caseId: 'case-1'));

		$this->assertNull(actual: $this->mandates(services: ['AuthorityUseLog' => $this->useLog(rows: 'nope')])->usesOf(caseId: 'case-1'));
		$this->assertSame(
			expected: [['act' => 'pay']],
			actual: $this->mandates(services: ['AuthorityUseLog' => $this->useLog(rows: [5 => ['act' => 'pay']])])->usesOf(caseId: 'case-1')
		);
	}//end testUsesOfReadsOnlyAList()
}//end class
