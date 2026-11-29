<?php

/**
 * Unit tests for the publication record a decision keeps.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Service\Publication
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Publication;

use OCA\Dossiq\Service\Publication\DecisionPublicationRecord;
use PHPUnit\Framework\TestCase;

/**
 * Pins the published record, the withdrawn mark and the save target.
 *
 * @covers \OCA\Dossiq\Service\Publication\DecisionPublicationRecord
 */
class DecisionPublicationRecordTest extends TestCase {

	/**
	 * A published decision carries the id, URL, state, category and moment, and keeps its own fields.
	 *
	 * @return void
	 */
	public function testThePublishedRecordReplacesTheOldOne(): void {
		$decision = (new DecisionPublicationRecord())->published(
			decision: ['title' => 'Besluit', 'wooPublication' => ['status' => 'withdrawn', 'withdrawnAt' => '2026-01-01']],
			published: ['caseId' => 'case-1', 'publicationId' => 'pub-1', 'publicationUrl' => '/p/pub-1'],
			category: 'c1',
		);

		$this->assertSame(expected: 'Besluit', actual: $decision['title']);
		$this->assertSame(
			expected: ['publicationId', 'publicationUrl', 'status', 'category', 'publishedAt'],
			actual: array_keys($decision['wooPublication'])
		);
		$this->assertSame(expected: 'pub-1', actual: $decision['wooPublication']['publicationId']);
		$this->assertSame(expected: '/p/pub-1', actual: $decision['wooPublication']['publicationUrl']);
		$this->assertSame(expected: 'published', actual: $decision['wooPublication']['status']);
		$this->assertSame(expected: 'c1', actual: $decision['wooPublication']['category']);
		$this->assertNotFalse(condition: strtotime($decision['wooPublication']['publishedAt']));
	}//end testThePublishedRecordReplacesTheOldOne()

	/**
	 * A withdrawn decision keeps its record and is marked withdrawn, with the moment.
	 *
	 * @return void
	 */
	public function testTheWithdrawnMarkKeepsTheRecord(): void {
		$decision = (new DecisionPublicationRecord())->withdrawn(
			decision: ['wooPublication' => ['publicationId' => 'pub-1', 'status' => 'published']],
		);

		$this->assertSame(expected: 'pub-1', actual: $decision['wooPublication']['publicationId']);
		$this->assertSame(expected: 'withdrawn', actual: $decision['wooPublication']['status']);
		$this->assertNotFalse(condition: strtotime($decision['wooPublication']['withdrawnAt']));
	}//end testTheWithdrawnMarkKeepsTheRecord()

	/**
	 * The decision is saved in the register and schema it was read from, under its own uuid.
	 *
	 * @return void
	 */
	public function testTheDecisionIsSavedInItsRegisterAndSchema(): void {
		$store = new class {
			/**
			 * The saves seen.
			 *
			 * @var list<array{object: array<string, mixed>, options: object}>
			 */
			public array $saves = [];

			/**
			 * Record a save.
			 *
			 * @param array<string, mixed> $object  The object.
			 * @param object               $options The save options.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, object $options): array {
				$this->saves[] = ['object' => $object, 'options' => $options];
				return $object;
			}//end saveObject()
		};

		(new DecisionPublicationRecord())->save(
			objectService: $store,
			target: ['register' => 'reg-1', 'decisionSchema' => 'decision', 'decisionId' => 'dec-1', 'case' => []],
			decision: ['title' => 'Besluit'],
		);

		$this->assertCount(expectedCount: 1, haystack: $store->saves);
		$this->assertSame(expected: ['title' => 'Besluit'], actual: $store->saves[0]['object']);
		$options = $store->saves[0]['options'];
		$this->assertSame(expected: 'dec-1', actual: $options->uuid);
		$this->assertSame(expected: 'reg-1', actual: $options->target->register);
		$this->assertSame(expected: 'decision', actual: $options->target->schema);
	}//end testTheDecisionIsSavedInItsRegisterAndSchema()
}//end class
