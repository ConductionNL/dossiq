<?php

/**
 * RuleFlags Unit Tests
 *
 * The facts one ZGW rule check reads about a request: which action it is,
 * what state the parent case type and the case are in, and whether the
 * caller forced the change.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\Zgw\RuleFlags;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for RuleFlags.
 */
#[CoversClass(\OCA\Dossiq\Service\Zgw\RuleFlags::class)]
final class RuleFlagsTest extends TestCase {

	/**
	 * Only the patch action is a patch.
	 *
	 * @return void
	 */
	public function testOnlyThePatchActionIsAPatch(): void {
		$patch = new RuleFlags(action: 'patch', parentCaseTypeDraft: null, caseClosed: null, hasGeforceerd: false);
		$this->assertTrue(condition: $patch->isPatch());

		foreach (['put', 'create', 'delete', 'PATCH', ''] as $action) {
			$other = new RuleFlags(action: $action, parentCaseTypeDraft: null, caseClosed: null, hasGeforceerd: false);
			$this->assertFalse(condition: $other->isPatch(), message: 'Action "' . $action . '" is not a patch.');
		}
	}//end testOnlyThePatchActionIsAPatch()

	/**
	 * The facts are carried as given, with unknown states kept unknown.
	 *
	 * @return void
	 */
	public function testTheFactsAreCarriedAsGiven(): void {
		$known = new RuleFlags(action: 'put', parentCaseTypeDraft: true, caseClosed: false, hasGeforceerd: true);
		$this->assertSame(expected: 'put', actual: $known->action);
		$this->assertTrue(condition: $known->parentCaseTypeDraft);
		$this->assertFalse(condition: $known->caseClosed);
		$this->assertTrue(condition: $known->hasGeforceerd);

		$unknown = new RuleFlags(action: 'put', parentCaseTypeDraft: null, caseClosed: null, hasGeforceerd: false);
		$this->assertNull(actual: $unknown->parentCaseTypeDraft);
		$this->assertNull(actual: $unknown->caseClosed);
		$this->assertFalse(condition: $unknown->hasGeforceerd);
	}//end testTheFactsAreCarriedAsGiven()
}//end class
