<?php

/**
 * AdviceTaskRow tests
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Advice
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Advice;

use OCA\Dossiq\Service\Advice\AdviceTaskRow;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * An advice task read back as the consultation row the case page shows.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Advice\AdviceTaskRow::class)]
class AdviceTaskRowTest extends TestCase {

	/**
	 * An open task is a requested row under its own uuid, the advisor taken from the assignee.
	 *
	 * @return void
	 */
	public function testAnOpenTaskIsRequested(): void {
		$row = (new AdviceTaskRow())->fromTask([
			'uuid' => 'task-1',
			'title' => 'Brandveiligheid',
			'assignee' => 'jdevries',
			'dueAt' => '2026-12-20',
			'createdAt' => '2026-12-01T09:00:00Z',
			'decidedAt' => '2026-12-05T09:00:00Z',
		]);

		self::assertSame([
			'id' => 'task-1',
			'task' => 'task-1',
			'subject' => 'Brandveiligheid',
			'advisor' => 'jdevries',
			'requestedAt' => '2026-12-01T09:00:00Z',
			'deadline' => '2026-12-20',
			'receivedAt' => null,
			'status' => 'requested',
		], $row);
	}//end testAnOpenTaskIsRequested()

	/**
	 * A finished task migrated from a consultation keeps the consultation's id and its received date.
	 *
	 * @return void
	 */
	public function testAMigratedAnsweredTaskKeepsItsRowId(): void {
		$row = (new AdviceTaskRow())->fromTask([
			'uuid' => 'task-2',
			'title' => 'Welstand',
			'assignee' => 'jdevries',
			'dueAt' => null,
			'isTerminal' => true,
			'state' => 'done',
			'decidedAt' => '2026-12-05T09:00:00Z',
			'metadata' => ['legacyRef' => 'adviesAanvraag/con-7', 'externalParty' => 'Welstandscommissie'],
		]);

		self::assertSame('con-7', $row['id']);
		self::assertSame('task-2', $row['task']);
		self::assertSame('Welstandscommissie', $row['advisor']);
		self::assertSame('received', $row['status']);
		self::assertSame('2026-12-05T09:00:00Z', $row['receivedAt']);
		self::assertNull($row['requestedAt']);
	}//end testAMigratedAnsweredTaskKeepsItsRowId()

	/**
	 * Data: finished tasks that are not an answer.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function unanswered(): array {
		return [
			'expired' => [['outcome' => 'expired', 'state' => 'cancelled'], 'expired'],
			'cancelled' => [['state' => 'cancelled'], 'withdrawn'],
		];
	}//end unanswered()

	/**
	 * An expired or cancelled task is never shown as received, and has no received date.
	 *
	 * @param array<string, mixed> $extra  The task's ending.
	 * @param string               $status The row status.
	 *
	 * @return void
	 */
	#[DataProvider('unanswered')]
	public function testAnUnansweredEndIsNotReceived(array $extra, string $status): void {
		$row = (new AdviceTaskRow())->fromTask($extra + [
			'uuid' => 'task-3',
			'title' => 'x',
			'dueAt' => null,
			'isTerminal' => true,
			'decidedAt' => '2026-12-05T09:00:00Z',
			'metadata' => ['legacyRef' => 'somethingElse/con-1'],
		]);

		self::assertSame($status, $row['status']);
		self::assertNull($row['receivedAt']);
		self::assertSame('task-3', $row['id'], 'a reference that is not a consultation keeps the task uuid');
		self::assertSame('', $row['advisor']);
	}//end testAnUnansweredEndIsNotReceived()
}//end class
