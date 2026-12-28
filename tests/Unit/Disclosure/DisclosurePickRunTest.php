<?php

/**
 * A disclosure pick run reads the source, key, custodian and location of one picked document from its pick.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Disclosure;

use OCA\Dossiq\Disclosure\DisclosurePickRun;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

class DisclosurePickRunTest extends TestCase {

	private function pickRun(array $pick): DisclosurePickRun {
		return new DisclosurePickRun('case-1', 'terms', $this->createMock(IUser::class), ['custodian-a'], $pick);
	}

	public function testThePickIsReadWithKeyAndCustodianTrimmed(): void {
		$run = $this->pickRun(['source' => 'mail', 'key' => '  msg-9 ', 'custodian' => " Legal\n", 'location' => '/Inbox/1']);

		$this->assertSame('mail', $run->source());
		$this->assertSame('msg-9', $run->key());
		$this->assertSame('Legal', $run->custodian());
		$this->assertSame('/Inbox/1', $run->location());
	}

	public function testAnEmptyPickReadsAsEmptyStrings(): void {
		$run = $this->pickRun([]);

		$this->assertSame('', $run->source());
		$this->assertSame('', $run->key());
		$this->assertSame('', $run->custodian());
		$this->assertSame('', $run->location());
		$this->assertSame([], $run->provenance);
		$this->assertSame('', $run->duplicateOf);
	}
}
