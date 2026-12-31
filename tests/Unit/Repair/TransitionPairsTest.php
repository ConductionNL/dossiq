<?php
/**
 * Unit tests for TransitionPairs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Repair\TransitionPairs;
use PHPUnit\Framework\TestCase;

/**
 * Wanted edges are added once, by their from and to status ids, and the stored ones are never touched.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
class TransitionPairsTest extends TestCase {

	/**
	 * An edge already on the template is not added again; a new one is appended after the stored ones.
	 *
	 * @return void
	 */
	public function testOnlyTheMissingEdgesAreAdded(): void {
		$stored = [['fromStatus' => 'a', 'toStatus' => 'b', 'note' => 'kept']];
		$wanted = [
			['fromStatus' => 'a', 'toStatus' => 'b', 'note' => 'ignored'],
			['fromStatus' => 'b', 'toStatus' => 'c'],
			['fromStatus' => 'b', 'toStatus' => 'c'],
		];

		[$merged, $added] = (new TransitionPairs())->withMissingEdges($stored, $wanted);

		$this->assertSame(1, $added);
		$this->assertSame([['fromStatus' => 'a', 'toStatus' => 'b', 'note' => 'kept'], ['fromStatus' => 'b', 'toStatus' => 'c']], $merged);
	}//end testOnlyTheMissingEdgesAreAdded()

	/**
	 * Nothing wanted changes nothing.
	 *
	 * @return void
	 */
	public function testNothingMissingAddsNothing(): void {
		$stored = [['fromStatus' => 'a', 'toStatus' => 'b']];

		[$merged, $added] = (new TransitionPairs())->withMissingEdges($stored, $stored);

		$this->assertSame(0, $added);
		$this->assertSame($stored, $merged);
	}//end testNothingMissingAddsNothing()

	/**
	 * A status is named by its id, its uuid, or a plain scalar; anything else is empty.
	 *
	 * @return void
	 */
	public function testAnIdIsReadFromAnArrayAnObjectOrAScalar(): void {
		$pairs = new TransitionPairs();
		$object = new class () implements \JsonSerializable {
			/**
			 * The serialised status.
			 *
			 * @return array<string,string>
			 */
			public function jsonSerialize(): array {
				return ['uuid' => 'u-1'];
			}
		};

		$this->assertSame('s1', $pairs->idOf(['id' => 's1', 'uuid' => 'x']));
		$this->assertSame('u-1', $pairs->idOf($object));
		$this->assertSame('7', $pairs->idOf(7));
		$this->assertSame('', $pairs->idOf(['other' => 1]));
		$this->assertSame('', $pairs->idOf(null));
		$this->assertSame('a>b', $pairs->pairKey(['id' => 'a'], 'b'));
	}//end testAnIdIsReadFromAnArrayAnObjectOrAScalar()

	/**
	 * Stored transitions come back as a list of arrays, whether they were JSON text or an array.
	 *
	 * @return void
	 */
	public function testTransitionsAreDecodedFromTextOrArray(): void {
		$pairs = new TransitionPairs();

		$this->assertSame([['fromStatus' => 'a']], $pairs->decoded('[{"fromStatus":"a"},"junk"]'));
		$this->assertSame([['fromStatus' => 'a']], $pairs->decoded([['fromStatus' => 'a'], 5]));
		$this->assertSame([], $pairs->decoded('not json'));
		$this->assertSame([], $pairs->decoded(null));
	}//end testTransitionsAreDecodedFromTextOrArray()
}//end class
