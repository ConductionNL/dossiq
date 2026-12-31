<?php

/**
 * The team-only scale: shared case types below the boundary, team-only above,
 * the teams of the team-only case types cleared to the top, administrators
 * bound to their groups.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Access
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-a-case-type-can-require-a-special-category-classification-and-keep-cases-to-its-team-req-sdc-safe-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Access;

use OCA\Dossiq\Service\Access\CaseTeamOnlyScale;
use OCA\Dossiq\Tests\Support\SiblingOpenRegister;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * Tests for {@see CaseTeamOnlyScale}.
 */
class CaseTeamOnlyScaleTest extends TestCase {

	/**
	 * Without a team-only case type there is no scale.
	 *
	 * @return void
	 */
	public function testNoTeamOnlyCaseTypeDeclaresNoScale(): void {
		$scale = new CaseTeamOnlyScale();

		$this->assertNull(actual: $scale->block(caseTypes: []));
		$this->assertNull(
			actual: $scale->block(
				caseTypes: [
					['id' => 'ct-vergunning', 'teams' => ['vergunningen'], 'teamOnly' => false],
					['id' => 'ct-melding', 'teams' => ['meldingen']],
				]
			)
		);
	}//end testNoTeamOnlyCaseTypeDeclaresNoScale()

	/**
	 * Shared case types rank below the boundary, team-only above, and only the team-only teams are cleared to the top.
	 *
	 * @return void
	 */
	public function testTeamOnlyCaseTypesRankAboveTheBoundaryAndOnlyTheirTeamsAreCleared(): void {
		$block = (new CaseTeamOnlyScale())->block(
			caseTypes: [
				['id' => 'ct-wmo', 'teams' => ['wijkteam-noord', ' '], 'teamOnly' => true],
				['id' => 'ct-vergunning', 'teams' => ['vergunningen'], 'teamOnly' => false],
				['id' => 'ct-jeugd', 'teams' => ['wijkteam-zuid', 'wijkteam-noord'], 'teamOnly' => true],
				['id' => 'ct-melding', 'teams' => []],
				['id' => '', 'teams' => ['nobody'], 'teamOnly' => true],
			]
		);

		$this->assertSame(
			expected: [
				'property' => 'caseType',
				'levels' => ['ct-melding', 'ct-vergunning', CaseTeamOnlyScale::BOUNDARY, 'ct-jeugd', 'ct-wmo'],
				'clearances' => [
					['group' => 'wijkteam-noord', 'level' => 'ct-wmo'],
					['group' => 'wijkteam-zuid', 'level' => 'ct-wmo'],
					['group' => 'dossiq-background-service', 'level' => 'ct-wmo'],
				],
				'default' => CaseTeamOnlyScale::BOUNDARY,
				'administratorClearance' => 'groups',
			],
			actual: $block
		);
		$this->assertNotContains(needle: ['group' => 'vergunningen', 'level' => 'ct-wmo'], haystack: $block['clearances']);
	}//end testTeamOnlyCaseTypesRankAboveTheBoundaryAndOnlyTheirTeamsAreCleared()

	/**
	 * An id listed both as shared and as team-only (two versions on one id) counts as team-only.
	 *
	 * @return void
	 */
	public function testTheStricterReadingOfAnIdWins(): void {
		$block = (new CaseTeamOnlyScale())->block(
			caseTypes: [
				['id' => 'ct-wmo', 'teams' => ['wijkteam-noord'], 'teamOnly' => false],
				['id' => 'ct-wmo', 'teams' => ['wijkteam-noord'], 'teamOnly' => true],
			]
		);

		$this->assertSame(expected: [CaseTeamOnlyScale::BOUNDARY, 'ct-wmo'], actual: $block['levels']);
	}//end testTheStricterReadingOfAnIdWins()

	/**
	 * A team-only case type without a team is read by the background account only.
	 *
	 * @return void
	 */
	public function testATeamOnlyCaseTypeWithoutATeamClearsOnlyTheBackgroundAccount(): void {
		$block = (new CaseTeamOnlyScale())->block(caseTypes: [['id' => 'ct-wmo', 'teams' => [], 'teamOnly' => true]]);

		$this->assertSame(expected: [['group' => 'dossiq-background-service', 'level' => 'ct-wmo']], actual: $block['clearances']);
	}//end testATeamOnlyCaseTypeWithoutATeamClearsOnlyTheBackgroundAccount()

	/**
	 * The block passes OpenRegister's own validator against the case schema's
	 * properties, run from the checkout beside this app in a process of its own.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testTheBlockIsOneOpenRegisterAccepts(): void {
		SiblingOpenRegister::loadNamespace(namespace: 'Service\\Rbac');
		$validator = 'OCA\\OpenRegister\\Service\\Rbac\\ClassificationDeclarationValidator';

		$block = (new CaseTeamOnlyScale())->block(
			caseTypes: [
				['id' => 'ct-wmo', 'teams' => ['wijkteam-noord'], 'teamOnly' => true],
				['id' => 'ct-vergunning', 'teams' => ['vergunningen'], 'teamOnly' => false],
			]
		);

		$this->assertSame(
			expected: [],
			actual: (new $validator())->validate(block: $block, properties: ['caseType' => ['type' => 'string']])
		);
	}//end testTheBlockIsOneOpenRegisterAccepts()
}//end class
