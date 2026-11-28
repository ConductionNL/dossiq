<?php

/**
 * Unit tests for CaseChangeGate.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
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
 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\CaseChangeGate;
use OCA\Dossiq\Kernel\Contracts\CaseAccessGuardInterface;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

/**
 * Tests the per-case mutation guard.
 */
final class CaseChangeGateTest extends TestCase {

	/**
	 * A caller the guard refuses is stopped with the guard's exception.
	 *
	 * @return void
	 */
	public function testARefusedCallerIsStopped(): void {
		$guard = $this->createMock(originalClassName: CaseAccessGuardInterface::class);
		$guard->method('assertCaseMutationAccess')->willThrowException(new OCSForbiddenException('not yours'));

		$this->expectException(exception: OCSForbiddenException::class);

		(new CaseChangeGate(caseAccessGuard: $guard))->requireChange(caseId: 'c-1', user: $this->createMock(originalClassName: IUser::class));
	}//end testARefusedCallerIsStopped()
}//end class
