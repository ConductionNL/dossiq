<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Command;

use OCA\Dossiq\Command\CopyMandatesToDecidiqCommand;
use OCA\Dossiq\Service\Mandate\MandateCopyToDecidiq;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * `occ dossiq:mandates:copy-to-decidiq [--dry-run]`.
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */
final class CopyMandatesToDecidiqCommandTest extends TestCase {

	/**
	 * The command over a copy that answers the given summary, recording whether it was asked to write.
	 *
	 * @param array<string, mixed> $summary The copy's answer.
	 * @param array<int, bool>     $writes  Collects the write flag of each call.
	 *
	 * @return CommandTester
	 */
	private function tester(array $summary, array &$writes): CommandTester {
		$copy = $this->createMock(MandateCopyToDecidiq::class);
		$copy->method('copy')->willReturnCallback(
			static function (bool $write, string $today) use ($summary, &$writes): array {
				$writes[] = $write;
				return $summary;
			}
		);

		return new CommandTester(new CopyMandatesToDecidiqCommand(copy: $copy));
	}//end tester()

	/**
	 * A dry run asks for no write and prints the counts with each skip reason.
	 *
	 * @return void
	 */
	public function testDryRunReportsAndDoesNotWrite(): void {
		$writes = [];
		$tester = $this->tester(summary: ['status' => 'ok', 'message' => '', 'copied' => 3, 'alreadyThere' => 1, 'failed' => 0, 'skipped' => ['the mandate is not active' => 2]], writes: $writes);

		$this->assertSame(Command::SUCCESS, $tester->execute(['--dry-run' => true]));
		$this->assertSame([false], $writes);
		$this->assertStringContainsString('dry run, nothing written', $tester->getDisplay());
		$this->assertStringContainsString('copied        = 3', $tester->getDisplay());
		$this->assertStringContainsString('skipped       = 2 (the mandate is not active)', $tester->getDisplay());
	}//end testDryRunReportsAndDoesNotWrite()

	/**
	 * Without --dry-run it writes; a failed write or a blocked copy exits non-zero.
	 *
	 * @return void
	 */
	public function testWritesAndFailsOnAFailedOrBlockedCopy(): void {
		$writes = [];
		$tester = $this->tester(summary: ['status' => 'ok', 'message' => '', 'copied' => 1, 'alreadyThere' => 0, 'failed' => 1, 'skipped' => []], writes: $writes);
		$this->assertSame(Command::FAILURE, $tester->execute([]));
		$this->assertSame([true], $writes);

		$blocked = $this->tester(summary: ['status' => 'blocked', 'message' => 'not configured', 'copied' => 0, 'alreadyThere' => 0, 'failed' => 0, 'skipped' => []], writes: $writes);
		$this->assertSame(Command::FAILURE, $blocked->execute([]));
		$this->assertStringContainsString('not configured', $blocked->getDisplay());
	}//end testWritesAndFailsOnAFailedOrBlockedCopy()
}//end class
