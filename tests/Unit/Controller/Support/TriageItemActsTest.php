<?php

/**
 * Unit tests for TriageItemActs.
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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\TriageItemActs;
use OCA\Dossiq\Kernel\Contracts\IntakeFanOutInterface;
use OCA\Dossiq\Kernel\Contracts\TriageSleepInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests the sleep of a triage item and the fan-out of a submission.
 */
final class TriageItemActsTest extends TestCase {

	/**
	 * The sleep runs as the actor it is given, and the fan-out answers what the fan-out made.
	 *
	 * @return void
	 */
	public function testTheSleepNamesItsActorAndTheFanOutAnswersItsResult(): void {
		$sleep = $this->createMock(originalClassName: TriageSleepInterface::class);
		$sleep->expects($this->once())->method('sleep')->with('e-1', '2026-12-01', 'later', 'jdevries')->willReturn(['id' => 'e-1']);
		$fanOut = $this->createMock(originalClassName: IntakeFanOutInterface::class);
		$fanOut->expects($this->once())->method('submit')->with('ct-1', ['a' => 1], 's-1')->willReturn(['created' => ['c-1']]);

		$acts = new TriageItemActs(sleep: $sleep, fanOut: $fanOut, logger: $this->createMock(originalClassName: LoggerInterface::class));

		self::assertSame(
			expected: [['id' => 'e-1'], ['created' => ['c-1']]],
			actual: [
				$acts->sleepUntil(entryId: 'e-1', sleep: ['until' => '2026-12-01', 'reason' => 'later'], actorId: 'jdevries')->getData(),
				$acts->submitFanOut(caseTypeId: 'ct-1', form: ['submission' => ['a' => 1], 'submissionId' => 's-1'])->getData(),
			]
		);
	}//end testTheSleepNamesItsActorAndTheFanOutAnswersItsResult()
}//end class
