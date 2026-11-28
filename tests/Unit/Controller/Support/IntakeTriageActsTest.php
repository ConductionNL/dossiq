<?php

/**
 * Unit tests for IntakeTriageActs.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\IntakeTriageActs;
use OCA\Dossiq\Kernel\Contracts\AdmissibilityJudgementInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeFanOutInterface;
use OCA\Dossiq\Kernel\Contracts\RefusalOutcomeInterface;
use OCA\Dossiq\Kernel\Contracts\TriageSleepInterface;
use OCP\AppFramework\Http;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests the intake acts and how they answer.
 */
final class IntakeTriageActsTest extends TestCase {

	/**
	 * A refusal that fails is a logged 500, and the sleep runs as the actor it is given.
	 *
	 * @return void
	 */
	public function testAFailedRefusalIsA500AndTheSleepNamesItsActor(): void {
		$refusal = $this->createMock(originalClassName: RefusalOutcomeInterface::class);
		$refusal->method('refuse')->willThrowException(new RuntimeException('store down'));
		$sleep = $this->createMock(originalClassName: TriageSleepInterface::class);
		$sleep->expects($this->once())->method('sleep')->with('e-1', '2026-12-01', 'later', 'jdevries')->willReturn(['id' => 'e-1']);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('Dossiq: refusing case c-1 failed: store down');
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('jdevries');

		$acts = new IntakeTriageActs(
			refusal: $refusal,
			admissibility: $this->createMock(originalClassName: AdmissibilityJudgementInterface::class),
			sleep: $sleep,
			fanOut: $this->createMock(originalClassName: IntakeFanOutInterface::class),
			logger: $logger,
		);

		$refused = $acts->refuseCase(caseId: 'c-1', reason: 'no', user: $user);
		self::assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $refused->getStatus());
		self::assertSame(expected: 'refusal-failed', actual: $refused->getData()['error']);

		$slept = $acts->sleepUntil(entryId: 'e-1', sleep: ['until' => '2026-12-01', 'reason' => 'later'], actorId: 'jdevries');
		self::assertSame(expected: ['id' => 'e-1'], actual: $slept->getData());
	}//end testAFailedRefusalIsA500AndTheSleepNamesItsActor()
}//end class
