<?php

/**
 * TriageItemActs refusal tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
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
 * @spec openspec/specs/kcc-routing/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\TriageItemActs;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\IntakeFanOutInterface;
use OCA\Dossiq\Kernel\Contracts\TriageSleepInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A refused sleep and a refused fan-out answer the refusal and log the operation.
 */
#[CoversClass(\OCA\Dossiq\Controller\Support\TriageItemActs::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\TranslatesRefusals::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
final class TriageItemActsCoverageTest extends TestCase {

	/**
	 * A refused sleep answers the refusal's status and names the entry in the log.
	 *
	 * @return void
	 */
	public function testARefusedSleepAnswersTheRefusal(): void {
		$sleep = $this->createMock(originalClassName: TriageSleepInterface::class);
		$sleep->method('sleep')->willThrowException(new RefusedException(rule: 'already-sleeping', sentence: ''));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with('TriageItemActs: sleep triage item e-1 refused', $this->anything());

		$acts = new TriageItemActs(sleep: $sleep, fanOut: $this->createMock(originalClassName: IntakeFanOutInterface::class), logger: $logger);
		$response = $acts->sleepUntil(entryId: 'e-1', sleep: ['until' => '2026-12-01', 'reason' => 'later'], actorId: 'jdevries');

		$this->assertSame(expected: RefusedException::STATUS_REFUSED, actual: $response->getStatus());
		$this->assertSame(expected: 'already-sleeping', actual: $response->getData()['error']);
	}//end testARefusedSleepAnswersTheRefusal()

	/**
	 * A refused fan-out answers the refusal's status and names the submission in the log.
	 *
	 * @return void
	 */
	public function testARefusedFanOutAnswersTheRefusal(): void {
		$fanOut = $this->createMock(originalClassName: IntakeFanOutInterface::class);
		$fanOut->method('submit')->willThrowException(
			new RefusedException(rule: 'no-routes', sentence: '', status: RefusedException::STATUS_UNPROCESSABLE)
		);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with('TriageItemActs: fan out submission s-1 refused', $this->anything());

		$acts = new TriageItemActs(sleep: $this->createMock(originalClassName: TriageSleepInterface::class), fanOut: $fanOut, logger: $logger);
		$response = $acts->submitFanOut(caseTypeId: 'ct-1', form: ['submission' => [], 'submissionId' => 's-1']);

		$this->assertSame(expected: RefusedException::STATUS_UNPROCESSABLE, actual: $response->getStatus());
		$this->assertSame(expected: 'no-routes', actual: $response->getData()['error']);
	}//end testARefusedFanOutAnswersTheRefusal()
}//end class
