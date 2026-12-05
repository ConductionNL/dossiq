<?php

/**
 * Unit tests for TriageQueueView.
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

use OCA\Dossiq\Controller\Support\TriageQueueView;
use OCA\Dossiq\Kernel\Contracts\CaseMatchSuggestionInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeLogInterface;
use OCA\Dossiq\Kernel\Contracts\TriageChannelInterface;
use OCA\Dossiq\Kernel\Contracts\TriageSleepInterface;
use PHPUnit\Framework\TestCase;

/**
 * Tests one page of the triage queue.
 */
final class TriageQueueViewTest extends TestCase {

	/**
	 * Every sleepable outcome is read, and what sleeps is counted, not listed.
	 *
	 * @return void
	 */
	public function testTheSleepingItemsAreCountedNotListed(): void {
		$log = $this->createMock(originalClassName: IntakeLogInterface::class);
		$log->expects($this->exactly(count: count(TriageSleepInterface::SLEEPABLE_OUTCOMES)))->method('search')
			->willReturnOnConsecutiveCalls([['id' => 'a']], [['id' => 'b']]);
		$sleep = $this->createMock(originalClassName: TriageSleepInterface::class);
		$sleep->method('awake')->willReturnCallback(static fn (array $queue): array => [$queue[0]]);
		$suggestions = $this->createMock(originalClassName: CaseMatchSuggestionInterface::class);
		$suggestions->method('annotate')->willReturnArgument(0);
		$suggestions->method('narrow')->willReturnArgument(0);
		$channels = $this->createMock(originalClassName: TriageChannelInterface::class);
		$channels->method('annotate')->willReturnArgument(0);
		$channels->method('narrow')->willReturnArgument(0);
		$channels->method('facet')->willReturn(['email' => 1]);

		$page = (new TriageQueueView(log: $log, sleep: $sleep, suggestions: $suggestions, channels: $channels))->page(suggestion: '', channel: '');

		self::assertSame(expected: [1, 1, ['email' => 1]], actual: [$page['total'], $page['sleeping'], $page['channels']]);
		self::assertSame(expected: 'a', actual: $page['results'][0]['id']);
	}//end testTheSleepingItemsAreCountedNotListed()
}//end class
