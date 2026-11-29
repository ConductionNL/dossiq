<?php

/**
 * The waiting-on-applicant flag is written as a system operation.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/termijn-pause-extension/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\AanvullingsverzoekService;
use OCA\Dossiq\Service\InformationRequestService;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The case declares `waitingOnApplicant` readOnly, so OpenRegister only takes
 * the write from a trusted system operation. Live, the unelevated write was
 * refused ("Cannot modify readOnly properties") and the flag never set.
 */
class AanvullingsverzoekWaitingFlagTest extends TestCase {
	/**
	 * A service whose OpenRegister write is recorded, with whether it ran elevated.
	 *
	 * The object service stands in for OpenRegister's: its runAsSystem() marks
	 * the scope, so a write made inside it reads as elevated.
	 *
	 * @param array<int, array{changes: array<string, mixed>, elevated: bool}> $writes Filled with each write.
	 *
	 * @return AanvullingsverzoekService
	 */
	private function service(array &$writes): AanvullingsverzoekService {
		$objectService = new class {
			/**
			 * Whether a system operation is running.
			 *
			 * @var boolean
			 */
			public bool $elevated = false;

			/**
			 * Run the operation inside the system scope.
			 *
			 * @param callable $operation The operation.
			 *
			 * @return mixed
			 */
			public function runAsSystem(callable $operation): mixed {
				$this->elevated = true;
				try {
					return $operation();
				} finally {
					$this->elevated = false;
				}
			}
		};

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnMap(
			[
				['register', '', 'dossiq'],
				['case_schema', '', 'case'],
			]
		);

		$service = $this->getMockBuilder(className: AanvullingsverzoekService::class)
			->setConstructorArgs(
				[
					'act' => $this->createMock(originalClassName: InformationRequestService::class),
					'settingsService' => $settings,
					'logger' => new NullLogger(),
				]
			)
			->onlyMethods(['patchObjectAsArray'])
			->getMock();

		$service->method('patchObjectAsArray')->willReturnCallback(
			function (...$args) use (&$writes, $objectService): array {
				$writes[] = [
					'changes' => $args['changes'] ?? $args[4] ?? [],
					'elevated' => $objectService->elevated,
				];
				return [];
			}
		);

		return $service;
	}//end service()

	/**
	 * Asking sets the flag and its moment, inside a system operation.
	 *
	 * @return void
	 */
	public function testTheFlagIsStampedAsASystemOperation(): void {
		$writes = [];
		$this->service(writes: $writes)->markCaseWaiting(caseId: 'case-1', since: '2026-11-29T03:00:00+00:00');

		$this->assertCount(expectedCount: 1, haystack: $writes);
		$this->assertSame(
			expected: ['waitingOnApplicant' => true, 'waitingOnApplicantSince' => '2026-11-29T03:00:00+00:00'],
			actual: $writes[0]['changes']
		);
		$this->assertTrue(condition: $writes[0]['elevated'], message: 'the readOnly flag is written as a system operation');
	}//end testTheFlagIsStampedAsASystemOperation()

	/**
	 * Closing the last request clears both fields, the same way.
	 *
	 * @return void
	 */
	public function testClearingTheFlagIsElevatedToo(): void {
		$writes = [];
		$this->service(writes: $writes)->markCaseWaiting(caseId: 'case-1', since: null);

		$this->assertSame(
			expected: ['waitingOnApplicant' => false, 'waitingOnApplicantSince' => null],
			actual: $writes[0]['changes']
		);
		$this->assertTrue(condition: $writes[0]['elevated']);
	}//end testClearingTheFlagIsElevatedToo()
}//end class
