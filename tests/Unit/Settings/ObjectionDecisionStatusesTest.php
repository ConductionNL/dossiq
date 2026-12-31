<?php

/**
 * Every status the objection decision service stores is one its schema allows.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/bezwaar-decision/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * `DecisionService::publish()` stores `awaiting-decidesk` while the decision app
 * decides; with an enum of draft and published only, a register that checks
 * enums refused every publish.
 */
class ObjectionDecisionStatusesTest extends TestCase {

	/**
	 * The statuses written in the service are all in the schema's enum.
	 *
	 * @return void
	 */
	public function testEveryStoredStatusIsAllowed(): void {
		$root = dirname(__DIR__, 3);
		$register = json_decode((string)file_get_contents($root . '/lib/Settings/dossiq_register.json'), true);
		$enum = $register['components']['schemas']['objectionDecision']['properties']['status']['enum'];

		$source = (string)file_get_contents($root . '/lib/Service/Objection/DecisionService.php');
		preg_match_all("/'status' => '([a-z-]+)'/", $source, $written);

		$this->assertNotSame(expected: [], actual: $written[1]);
		$this->assertSame(expected: [], actual: array_values(array_diff($written[1], $enum)));
		$this->assertContains(needle: 'published', haystack: $enum);
	}//end testEveryStoredStatusIsAllowed()
}//end class
