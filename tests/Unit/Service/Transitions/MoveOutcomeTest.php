<?php

/**
 * A status move answers ok when every action ran and partial, with a warning, when some did not.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Transitions;

use OCA\Dossiq\Service\Transitions\MoveOutcome;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class MoveOutcomeTest extends TestCase {

	public function testWhenEveryActionRanTheStatusIsOkAndNothingIsLogged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		$dispatched = [['type' => 'notify', 'ok' => true], ['type' => 'task']];

		$answer = (new MoveOutcome($logger))->answer('case-1', [['id' => 's1'], $dispatched]);

		$this->assertSame('ok', $answer['status']);
		$this->assertSame(['id' => 's1'], $answer['statusRecord']);
		$this->assertSame($dispatched, $answer['dispatchedActions']);
		$this->assertSame([], $answer['failedActions']);
	}

	public function testAFailedActionMakesTheMovePartialAndNamesTheFailure(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('did not run'),
			$this->callback(static fn (array $context): bool => $context['count'] === 2 && $context['case'] === 'case-1')
		);
		$dispatched = [
			['type' => 'notify', 'ok' => false, 'error' => 'mail_down'],
			['type' => 'task', 'ok' => true],
			['type' => 'archive', 'ok' => false],
			'not a row',
		];

		$answer = (new MoveOutcome($logger))->answer('case-1', [['id' => 's1'], $dispatched]);

		$this->assertSame('partial', $answer['status']);
		$this->assertSame(
			[['type' => 'notify', 'error' => 'mail_down'], ['type' => 'archive', 'error' => 'action_failed']],
			$answer['failedActions']
		);
	}
}
