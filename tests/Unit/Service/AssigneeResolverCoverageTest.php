<?php

/**
 * AssigneeResolver team coverage tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/task-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\AssigneeResolver;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The team a case is handled by: its own, else its case type's default group.
 *
 * @covers \OCA\Dossiq\Service\AssigneeResolver
 * @uses   \OCA\Dossiq\Service\CaseType\CaseTypeHandling
 */
class AssigneeResolverCoverageTest extends TestCase {

	/**
	 * The resolver.
	 *
	 * @return AssigneeResolver
	 */
	private function resolver(): AssigneeResolver {
		return new AssigneeResolver(logger: $this->createMock(originalClassName: LoggerInterface::class));
	}//end resolver()

	/**
	 * The case's own group wins over the case type's.
	 *
	 * @return void
	 */
	public function testCasesOwnGroupWins(): void {
		$this->assertSame(
			expected: 'team-case',
			actual: $this->resolver()->resolveTeam(
				case: ['assignedGroup' => ['id' => ' team-case ']],
				caseType: ['handling' => ['defaultGroup' => 'team-type']]
			)
		);
	}//end testCasesOwnGroupWins()

	/**
	 * Without its own group, the case type's default group, else its first intake department, is used.
	 *
	 * @return void
	 */
	public function testCaseTypeDefaultGroupIsTheFallback(): void {
		$resolver = $this->resolver();

		$this->assertSame(expected: 'team-type', actual: $resolver->resolveTeam(case: [], caseType: ['handling' => ['defaultGroup' => 'team-type']]));
		$this->assertSame(
			expected: 'vergunningen',
			actual: $resolver->resolveTeam(case: ['assignedGroup' => ''], caseType: ['intakeDestinations' => ['x', ['department' => 'vergunningen']]])
		);
		$this->assertSame(expected: '', actual: $resolver->resolveTeam(case: [], caseType: []));
	}//end testCaseTypeDefaultGroupIsTheFallback()
}//end class
