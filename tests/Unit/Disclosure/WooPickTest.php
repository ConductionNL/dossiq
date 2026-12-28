<?php

/**
 * Unit tests for DisclosurePickRun and DisclosurePickedFile: a pick reads its source, key,
 * custodian and location from the picked entry, and a picked file is
 * fingerprinted by the SHA-256 of its content.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Disclosure;

use OCA\Dossiq\Disclosure\DisclosurePickedFile;
use OCA\Dossiq\Disclosure\DisclosurePickRun;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Dossiq\Disclosure\DisclosurePickRun::class)]
#[CoversClass(\OCA\Dossiq\Disclosure\DisclosurePickedFile::class)]
class WooPickTest extends TestCase {

	/**
	 * A pick run over one pick.
	 *
	 * @param array<string, mixed> $pick The pick.
	 *
	 * @return DisclosurePickRun The run.
	 */
	private function pickRun(array $pick): DisclosurePickRun {
		return new DisclosurePickRun(
			caseId: 'case-1',
			terms: 'subsidie',
			user: $this->createMock(originalClassName: IUser::class),
			custodians: ['team-a'],
			pick: $pick
		);
	}//end run()

	public function testThePickedEntryIsReadWithKeyAndCustodianTrimmed(): void {
		$run = $this->pickRun(['source' => 'files', 'key' => ' /Woo/brief.pdf ', 'custodian' => ' alice ', 'location' => ' Map 3 ']);

		$this->assertSame('files', $run->source());
		$this->assertSame('/Woo/brief.pdf', $run->key());
		$this->assertSame('alice', $run->custodian());
		$this->assertSame(' Map 3 ', $run->location());
		$this->assertSame([], $run->provenance);
		$this->assertSame('', $run->duplicateOf);
	}//end testThePickedEntryIsReadWithKeyAndCustodianTrimmed()

	public function testAMissingFieldReadsAsEmptyAndScalarsAreCast(): void {
		$run = $this->pickRun(['key' => 42]);

		$this->assertSame('', $run->source());
		$this->assertSame('42', $run->key());
		$this->assertSame('', $run->custodian());
		$this->assertSame('', $run->location());
	}//end testAMissingFieldReadsAsEmptyAndScalarsAreCast()

	public function testAPickedFileIsFingerprintedByItsContent(): void {
		$file = new DisclosurePickedFile(fileName: 'brief.pdf', content: 'abc');

		$this->assertSame('ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad', $file->sha256());
		$this->assertSame('', $file->mimeType);
		$this->assertSame(
			hash('sha256', ''),
			(new DisclosurePickedFile(fileName: 'empty.txt', content: '', mimeType: 'text/plain'))->sha256()
		);
	}//end testAPickedFileIsFingerprintedByItsContent()
}//end class
