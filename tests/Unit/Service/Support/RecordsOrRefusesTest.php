<?php

/**
 * RecordsOrRefuses — a register write that is recorded or refused.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Support;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Support\RecordsOrRefuses;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

/**
 * A stored row comes back; a failure or an empty answer becomes the named refusal.
 *
 * @covers \OCA\Dossiq\Service\Support\RecordsOrRefuses
 */
final class RecordsOrRefusesTest extends TestCase {

	/**
	 * A class exposing the trait's write.
	 *
	 * @return object
	 */
	private function subject(): object {
		return new class() {
			use RecordsOrRefuses {
				recorded as public;
			}
		};
	}//end subject()

	/**
	 * The refusal the tests ask for, carrying the cause it was given.
	 *
	 * @param Throwable|null $previous The failure, if any.
	 *
	 * @return RefusedException
	 */
	private function refusal(?Throwable $previous): RefusedException {
		return new RefusedException(
			rule: 'unwritable',
			sentence: 'Not recorded.',
			status: RefusedException::STATUS_INDETERMINATE,
			previous: $previous,
		);
	}//end refusal()

	/**
	 * The stored row is returned untouched.
	 *
	 * @return void
	 */
	public function testReturnsTheStoredRow(): void {
		$row = $this->subject()->recorded(
			write: static fn() => ['id' => 'abc'],
			refusal: fn(?Throwable $previous) => $this->refusal(previous: $previous),
		);

		self::assertSame(expected: ['id' => 'abc'], actual: $row);
	}//end testReturnsTheStoredRow()

	/**
	 * A write that throws is refused, with the failure as the cause.
	 *
	 * @return void
	 */
	public function testRefusesAThrowingWriteWithItsCause(): void {
		$failure = new RuntimeException('register down');

		try {
			$this->subject()->recorded(
				write: static function () use ($failure): never {
					throw $failure;
				},
				refusal: fn(?Throwable $previous) => $this->refusal(previous: $previous),
			);
			self::fail(message: 'The write should have been refused.');
		} catch (RefusedException $refused) {
			self::assertSame(expected: $failure, actual: $refused->getPrevious());
		}
	}//end testRefusesAThrowingWriteWithItsCause()

	/**
	 * A write that answers nothing is refused, with no cause.
	 *
	 * @return void
	 */
	public function testRefusesAnEmptyAnswer(): void {
		$this->expectException(exception: RefusedException::class);

		$this->subject()->recorded(
			write: static fn() => null,
			refusal: fn(?Throwable $previous) => $this->refusal(previous: $previous),
		);
	}//end testRefusesAnEmptyAnswer()
}//end class
