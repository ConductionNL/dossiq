<?php

/**
 * ChecksIdentificatieUnique — the identificatie uniqueness check of a ZGW body.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Support;

use OCA\Dossiq\Service\Support\ChecksIdentificatieUnique;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversTrait;

/**
 * No identificatie asks nothing; one is checked with its bronorganisatie.
 *
 */
#[CoversTrait(\OCA\Dossiq\Service\Support\ChecksIdentificatieUnique::class)]
final class ChecksIdentificatieUniqueTest extends TestCase {

	/**
	 * A class using the trait that records the uniqueness question.
	 *
	 * @return object
	 */
	private function subject(): object {
		return new class() {
			use ChecksIdentificatieUnique {
				checkIdentificatieUnique as public;
			}

			/**
			 * The questions asked.
			 *
			 * @var array<int, array<string, string>>
			 */
			public array $asked = [];

			/**
			 * The recorded uniqueness check.
			 *
			 * @param array{value: string, search: string} $first      The first value and search field.
			 * @param array{value: string, search: string} $second     The second value and search field.
			 * @param string                               $errorField The field an error names.
			 *
			 * @return array<string, mixed>|null
			 */
			private function checkFieldUniqueness(array $first, array $second, string $errorField): ?array {
				$this->asked[] = [$first['value'], $first['search'], $second['value'], $second['search'], $errorField];
				return ['status' => 400];
			}
		};
	}//end subject()

	/**
	 * The check is asked with the identificatie and bronorganisatie.
	 *
	 * @return void
	 */
	public function testAsksWithBothFields(): void {
		$subject = $this->subject();

		self::assertNull($subject->checkIdentificatieUnique([]));
		self::assertSame([], $subject->asked);
		self::assertSame(['status' => 400], $subject->checkIdentificatieUnique(['identificatie' => 'Z1', 'bronorganisatie' => '123']));
		self::assertSame([['Z1', 'identifier', '123', 'sourceOrganisation', 'identificatie']], $subject->asked);
		$subject->checkIdentificatieUnique(['identificatie' => 'Z2']);
		self::assertSame(['Z2', 'identifier', '', 'sourceOrganisation', 'identificatie'], $subject->asked[1]);
	}//end testAsksWithBothFields()
}//end class
