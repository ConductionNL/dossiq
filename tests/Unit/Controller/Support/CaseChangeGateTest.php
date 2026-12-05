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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\CaseChangeGate;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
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
		$guard = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$guard->method('assertAllowsHandle')->willThrowException(new OCSForbiddenException('not yours'));

		$this->expectException(exception: OCSForbiddenException::class);

		(new CaseChangeGate(caseAccessGuard: $guard))->requireChange(caseId: 'c-1', user: $this->createMock(originalClassName: IUser::class));
	}//end testARefusedCallerIsStopped()

	/**
	 * For a plain controller the refusal is a 403 answer, and an allowed caller gets none.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-5
	 */
	public function testTheRefusalIsA403AnswerAndNoneForAnAllowedCaller(): void {
		$refusing = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$refusing->method('assertAllowsHandle')->willThrowException(new OCSForbiddenException('not yours'));
		$user = $this->createMock(originalClassName: IUser::class);

		$refusal = (new CaseChangeGate(caseAccessGuard: $refusing))->refusal(caseId: 'c-1', user: $user);
		$this->assertNotNull(actual: $refusal);
		$this->assertSame(expected: 403, actual: $refusal->getStatus());
		$this->assertSame(expected: ['error' => 'Not authorized'], actual: $refusal->getData());

		$allowing = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$allowing->expects($this->once())->method('assertAllowsHandle')->with('c-1', $user);
		$this->assertNull(actual: (new CaseChangeGate(caseAccessGuard: $allowing))->refusal(caseId: 'c-1', user: $user));
	}//end testTheRefusalIsA403AnswerAndNoneForAnAllowedCaller()
}//end class
