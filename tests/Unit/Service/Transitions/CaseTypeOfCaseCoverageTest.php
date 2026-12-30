<?php

/**
 * CaseTypeOfCase coverage tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Transitions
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
 * @spec openspec/specs/financial-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Transitions;

use OCA\Dossiq\Service\Transitions\CaseTypeOfCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The case type uuid read off a case, in every shape a case carries it.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Transitions\CaseTypeOfCase::class)]
class CaseTypeOfCaseCoverageTest extends TestCase {

	/**
	 * The shapes and the uuid each yields.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function cases(): array {
		return [
			'plain string, trimmed' => [['caseType' => ' ct-1 '], 'ct-1'],
			'expanded with id'      => [['caseType' => ['id' => 'ct-2', '@self' => ['id' => 'other']]], 'ct-2'],
			'expanded with @self'   => [['caseType' => ['@self' => ['id' => 'ct-3']]], 'ct-3'],
			'expanded without id'   => [['caseType' => ['title' => 'Vergunning']], ''],
			'no case type'          => [[], ''],
		];
	}//end cases()

	/**
	 * Each shape yields its uuid.
	 *
	 * @param array<string, mixed> $case     The case.
	 * @param string               $expected The uuid.
	 *
	 * @return void
	 */
	#[DataProvider('cases')]
	public function testIdOf(array $case, string $expected): void {
		$this->assertSame(expected: $expected, actual: (new CaseTypeOfCase())->idOf(case: $case));
	}//end testIdOf()
}//end class
