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
	 * @param array<int, array{changes: array<string, mixed>, elevated: bool}> $writes Filled with each write.
	 *
	 * @return AanvullingsverzoekService
	 */
	private function service(array &$writes): AanvullingsverzoekService {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn(new \stdClass());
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
			function (...$args) use (&$writes): array {
				$context = '\OCA\OpenRegister\Service\SystemOperationContext';
				$writes[] = [
					'changes' => $args['changes'] ?? $args[4] ?? [],
					'elevated' => class_exists($context) === true && $context::isActive() === true,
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
		$this->service($writes)->markCaseWaiting('case-1', '2026-11-29T03:00:00+00:00');

		$this->assertCount(1, $writes);
		$this->assertSame(
			['waitingOnApplicant' => true, 'waitingOnApplicantSince' => '2026-11-29T03:00:00+00:00'],
			$writes[0]['changes']
		);
		if (class_exists('\OCA\OpenRegister\Service\SystemOperationContext') === true) {
			$this->assertTrue($writes[0]['elevated'], 'the readOnly flag is written as a system operation');
		}
	}//end testTheFlagIsStampedAsASystemOperation()

	/**
	 * Closing the last request clears both fields, the same way.
	 *
	 * @return void
	 */
	public function testClearingTheFlagIsElevatedToo(): void {
		$writes = [];
		$this->service($writes)->markCaseWaiting('case-1', null);

		$this->assertSame(
			['waitingOnApplicant' => false, 'waitingOnApplicantSince' => null],
			$writes[0]['changes']
		);
		if (class_exists('\OCA\OpenRegister\Service\SystemOperationContext') === true) {
			$this->assertTrue($writes[0]['elevated']);
		}
	}//end testClearingTheFlagIsElevatedToo()
}//end class
