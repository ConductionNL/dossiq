<?php

/**
 * The shipped Woo request import declaration reads an opencatalogi record into
 * the case it has always produced.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Service\Import
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/specs/case-record-import/spec.md#requirement-a-case-type-declares-how-another-apps-records-become-its-cases-req-cri-001
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Import;

use OCA\Dossiq\Service\Import\RecordCaseMapping;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use PHPUnit\Framework\TestCase;

/**
 * Pins every value the Woo declaration writes, so a change to the mapping
 * cannot move one without this test saying so.
 */
class RecordCaseMappingWooDeclarationTest extends TestCase {
	use MakesCaseDateNormaliser;

	/**
	 * The register fragment that ships the Woo request case type and its import.
	 *
	 * @var string
	 */
	private const FRAGMENT = __DIR__ . '/../../../../lib/Settings/register.d/81-woo-verzoek-version-2.json';

	/**
	 * The Woo request import as it ships.
	 *
	 * @return array<string, mixed>
	 */
	private function wooDeclaration(): array {
		$found = $this->findImport(node: json_decode(json: (string)file_get_contents(filename: self::FRAGMENT), associative: true));
		self::assertIsArray(actual: $found);
		return $found;
	}//end wooDeclaration()

	/**
	 * The first record import anywhere in a tree.
	 *
	 * @param mixed $node The tree.
	 *
	 * @return array<string, mixed>|null
	 */
	private function findImport(mixed $node): ?array {
		if (is_array(value: $node) === false) {
			return null;
		}

		if (isset($node['recordImports'][0]) === true && is_array(value: $node['recordImports'][0]) === true) {
			return $node['recordImports'][0];
		}

		foreach ($node as $child) {
			$found = $this->findImport(node: $child);
			if ($found !== null) {
				return $found;
			}
		}

		return null;
	}//end findImport()

	/**
	 * A suspended Woo request lands with every declared value where it always did.
	 *
	 * @return void
	 */
	public function testAWooRequestMapsAsBefore(): void {
		$mapped = (new RecordCaseMapping(dates: $this->caseDates()))->map(
			import: $this->wooDeclaration(),
			record: [
				'@id' => 'wr-7',
				'reference' => 'WOO-2026-0007',
				'status' => 'awaiting_clarification',
				'requestedInformation' => 'Alle stukken over de herinrichting van de Dorpsstraat',
				'receivedAt' => '2026-10-05T10:00:00+02:00',
				'channel' => 'counter',
				'extensionCount' => '1',
				'extensionReason' => 'Zienswijze derden',
				'dueAt' => '2026-11-30',
				'requesterName' => 'Sanne de Vries',
				'requesterEmail' => 'sanne@example.nl',
				'requesterPhone' => '0612345678',
				'requesterAddress' => 'Lindelaan 14, Zuiddrecht',
			],
			recordId: 'wr-7',
			caseTypeId: 'type-woo'
		);

		self::assertSame(
			expected: [
				'caseType' => 'type-woo',
				'title' => 'Alle stukken over de herinrichting van de Dorpsstraat',
				'description' => 'Alle stukken over de herinrichting van de Dorpsstraat',
				'startDate' => '2026-10-05',
				'receivedAt' => '2026-10-05T10:00:00+02:00',
				'intakeChannel' => 'balie',
				'extensionCount' => 1,
				'wooRequest' => [
					'onderwerp' => 'Alle stukken over de herinrichting van de Dorpsstraat',
					'omschrijving' => 'Alle stukken over de herinrichting van de Dorpsstraat',
					'origin' => 'opencatalogi',
					'originReference' => 'wr-7',
					'verzoekerNaam' => 'Sanne de Vries',
					'verzoekerEmail' => 'sanne@example.nl',
					'verzoekerTelefoon' => '0612345678',
					'verzoekerAdres' => 'Lindelaan 14, Zuiddrecht',
				],
				'status' => '3c0f5a00-0000-4000-a000-00000000b012',
				'formerReferences' => [['application' => 'opencatalogi', 'reference' => 'WOO-2026-0007']],
			],
			actual: $mapped['case']
		);
		self::assertSame(
			expected: ['state' => 'suspended', 'endDate' => '2026-11-30', 'extensions' => 1, 'extensionReason' => 'Zienswijze derden', 'closedOn' => ''],
			actual: $mapped['term']
		);
		self::assertSame(expected: '', actual: $mapped['result']);
	}//end testAWooRequestMapsAsBefore()
}//end class
