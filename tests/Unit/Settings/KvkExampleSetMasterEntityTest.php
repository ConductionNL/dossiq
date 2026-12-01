<?php

/**
 * The KvK set's parties carry the master entity Pipelinq's clients carry.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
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
 *
 * @spec openspec/changes/kvk-parties-master-entity/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Every company and the three entrepreneurs who are Pipelinq clients share their master entity.
 *
 * @spec openspec/changes/kvk-parties-master-entity/specs/example-sets/spec.md
 */
class KvkExampleSetMasterEntityTest extends TestCase {

	/**
	 * Companies carry 6b766b00-0000-4000-8000-0000 plus their KVK number, the three persons a fixed ref.
	 *
	 * @return void
	 */
	public function testThePartiesCarryTheSharedMasterEntity(): void {
		$set = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/example-sets/kvk.json'), true);

		$refs = [];
		foreach ($set['objects'] as $object) {
			$ref = (string)($object['data']['masterEntityRef'] ?? '');
			if (($object['schema'] ?? '') === 'kvkCompany') {
				self::assertMatchesRegularExpression(
					pattern: '/^6b766b00-0000-4000-8000-0000\{\{cast:[a-z]+\.kvk\}\}$/',
					string: $ref,
					message: $object['key'] . ' has no shared master entity'
				);
			}

			if ($ref !== '') {
				$refs[$object['key']] = $ref;
			}
		}

		self::assertSame(expected: '6b766b00-0000-4000-8001-000000000001', actual: ($refs['persoon-fenna'] ?? null));
		self::assertSame(expected: '6b766b00-0000-4000-8001-000000000002', actual: ($refs['persoon-tim'] ?? null));
		self::assertSame(expected: '6b766b00-0000-4000-8001-000000000003', actual: ($refs['persoon-sem'] ?? null));
		self::assertCount(expectedCount: 11, haystack: array_unique($refs));
	}//end testThePartiesCarryTheSharedMasterEntity()
}//end class
