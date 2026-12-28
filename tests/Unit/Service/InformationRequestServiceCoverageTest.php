<?php

/**
 * InformationRequestService term lookup refusal tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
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
 * @spec openspec/specs/termijn-pause-extension/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\CaseTermsService;
use OCA\Dossiq\Service\DeadlinePauseService;
use OCA\Dossiq\Service\InformationRequestService;
use OCA\Dossiq\Service\TermNotificationService;
use OCA\Dossiq\Service\TermService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Only the statutory term is suspended or resumed; without one the act is refused.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\InformationRequestService::class)]
#[UsesClass(\OCA\Dossiq\Service\TermKind::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
class InformationRequestServiceCoverageTest extends TestCase {

	/**
	 * A service over a case whose terms are the given instances.
	 *
	 * @param array<int, array<string, mixed>> $instances The term instances.
	 *
	 * @return InformationRequestService The service.
	 */
	private function service(array $instances): InformationRequestService {
		$terms = $this->createMock(originalClassName: TermService::class);
		$terms->method('instancesForCase')->with('case-1')->willReturn($instances);
		$pause = $this->createMock(originalClassName: DeadlinePauseService::class);
		$pause->expects($this->never())->method($this->anything());

		return new InformationRequestService(
			termService: $terms,
			pause: $pause,
			notifications: $this->createMock(originalClassName: TermNotificationService::class),
			terms: $this->createMock(originalClassName: CaseTermsService::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
	}//end service()

	/**
	 * A running internal term is not the one an information request suspends.
	 *
	 * @return void
	 */
	public function testARunningInternalTermIsNotSuspended(): void {
		try {
			$this->service(instances: [['id' => 'i1', 'kind' => 'internal', 'status' => 'lopend']])
				->ask(caseId: 'case-1', items: ['Plattegrond'], recipient: 'a@example.org', durationDays: 14);
			self::fail(message: 'expected a refusal');
		} catch (RefusedException $e) {
			self::assertSame(expected: 'no-running-term-to-suspend', actual: $e->getRule());
			self::assertSame(expected: RefusedException::STATUS_UNPROCESSABLE, actual: $e->getStatus());
		}
	}//end testARunningInternalTermIsNotSuspended()

	/**
	 * Receiving information on a case whose statutory term is not suspended is refused.
	 *
	 * @return void
	 */
	public function testReceivingWithoutASuspendedTermIsRefused(): void {
		try {
			$instances = [['id' => 'i1', 'kind' => 'statutory', 'status' => 'lopend'], ['id' => 'i2', 'kind' => 'internal', 'status' => 'paused']];
			$this->service(instances: $instances)
				->receive(caseId: 'case-1', items: ['Plattegrond']);
			self::fail(message: 'expected a refusal');
		} catch (RefusedException $e) {
			self::assertSame(expected: 'no-suspended-term-to-resume', actual: $e->getRule());
			self::assertSame(expected: 'This case has no suspended term, so there is nothing to resume.', actual: $e->getSentence());
		}
	}//end testReceivingWithoutASuspendedTermIsRefused()
}//end class
