<?php

/**
 * MandateMatrix normalisation tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Tenant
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
 * @spec openspec/specs/tenant-mandate/spec.md#requirement-mandate-matrix-validation-per-action-req-002-d-req-006-d
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Tenant;

use OCA\Dossiq\Service\Tenant\MandateMatrix;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * An unreadable matrix denies everything; a row without one gets the municipal template.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Tenant\MandateMatrix::class)]
class MandateMatrixCoverageTest extends TestCase {

	/**
	 * A matrix stored as text that is not JSON denies every action.
	 *
	 * @return void
	 */
	public function testUnreadableTextDeniesEverything(): void {
		self::assertSame(expected: [], actual: (new MandateMatrix())->normalise(matrixField: '{not json'));
		self::assertSame(expected: ['viewer' => []], actual: (new MandateMatrix())->normalise(matrixField: '{"viewer":[]}'));
		self::assertSame(expected: ['viewer' => ['read' => true]], actual: (new MandateMatrix())->normalise(matrixField: ['viewer' => ['read' => true]]));
	}//end testUnreadableTextDeniesEverything()

	/**
	 * A mandate row without a matrix gets the common municipal template.
	 *
	 * @return void
	 */
	public function testNoMatrixGetsTheTemplate(): void {
		self::assertSame(
			expected: [
				'tenant_admin' => ['*' => true],
				'case_handler' => ['create' => true, 'edit' => true, 'status_update' => true],
				'viewer' => [],
			],
			actual: (new MandateMatrix())->normalise(matrixField: null)
		);
	}//end testNoMatrixGetsTheTemplate()
}//end class
