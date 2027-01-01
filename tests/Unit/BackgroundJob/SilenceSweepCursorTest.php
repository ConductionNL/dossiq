<?php

/**
 * The silence sweep cursor remembers where a sweep stopped and when the last full pass finished.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\BackgroundJob;

use OCA\Dossiq\BackgroundJob\SilenceSweepCursor;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use PHPUnit\Framework\TestCase;

class SilenceSweepCursorTest extends TestCase {

	/**
	 * @var array<string, string>
	 */
	private array $stored = [];

	private function cursor(): SilenceSweepCursor {
		$settings = $this->createMock(SettingsServiceInterface::class);
		$settings->method('getConfigValue')->willReturnCallback(fn (string $key, string $default = ''): string => ($this->stored[$key] ?? $default));
		$settings->method('setConfigValue')->willReturnCallback(function (string $key, string $value): void {
			$this->stored[$key] = $value;
		});

		return new SilenceSweepCursor($settings);
	}

	public function testWithNothingStoredASweepStartsAtTheBeginning(): void {
		$this->assertSame(['type' => '', 'offset' => 0], $this->cursor()->start());
	}

	public function testAStoppedSweepResumesWhereItStopped(): void {
		$cursor = $this->cursor();
		$cursor->stopAt('woo', 40);

		$this->assertSame(['type' => 'woo', 'offset' => 40], $cursor->start());
	}

	public function testAnUnreadableOrNegativeCursorFallsBackSafely(): void {
		$this->stored[SilenceSweepCursor::KEY_CURSOR] = 'not json';
		$this->assertSame(['type' => '', 'offset' => 0], $this->cursor()->start());

		$this->stored[SilenceSweepCursor::KEY_CURSOR] = '{"type":"woo","offset":-5}';
		$this->assertSame(['type' => 'woo', 'offset' => 0], $this->cursor()->start());
	}

	public function testASweepIsDueWhenNoPassFinishedYetOrOneIsHalfDone(): void {
		$cursor = $this->cursor();
		$this->assertTrue($cursor->due(1000));

		$cursor->finish(1000);
		$this->assertFalse($cursor->due(1000));

		$cursor->stopAt('woo', 10);
		$this->assertTrue($cursor->due(1001));
	}

	public function testAFinishedPassIsDueAgainAfterADay(): void {
		$cursor = $this->cursor();
		$cursor->finish(1000);

		$this->assertFalse($cursor->due(1000 + SilenceSweepCursor::PASS_INTERVAL - 1));
		$this->assertTrue($cursor->due(1000 + SilenceSweepCursor::PASS_INTERVAL));
	}

	public function testFinishingClearsTheCursor(): void {
		$cursor = $this->cursor();
		$cursor->stopAt('woo', 10);
		$cursor->finish(5);

		$this->assertSame(['type' => '', 'offset' => 0], $cursor->start());
	}
}
