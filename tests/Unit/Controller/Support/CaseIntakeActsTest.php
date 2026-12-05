<?php

/**
 * Unit tests for CaseIntakeActs.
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

use OCA\Dossiq\Controller\Support\CaseIntakeActs;
use OCA\Dossiq\Kernel\Contracts\AdmissibilityJudgementInterface;
use OCA\Dossiq\Kernel\Contracts\RefusalOutcomeInterface;
use OCP\AppFramework\Http;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests the refusal and the admissibility verdict at intake.
 */
final class CaseIntakeActsTest extends TestCase {

	/**
	 * A refusal or a verdict that fails is a logged 500.
	 *
	 * @return void
	 */
	public function testAFailedRefusalAndAFailedVerdictAreLogged500s(): void {
		$refusal = $this->createMock(originalClassName: RefusalOutcomeInterface::class);
		$refusal->method('refuse')->willThrowException(new RuntimeException('store down'));
		$admissibility = $this->createMock(originalClassName: AdmissibilityJudgementInterface::class);
		$admissibility->method('judge')->willThrowException(new RuntimeException('store down'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->exactly(count: 2))->method('error');
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('jdevries');

		$acts = new CaseIntakeActs(refusal: $refusal, admissibility: $admissibility, logger: $logger);

		$refused = $acts->refuseCase(caseId: 'c-1', reason: 'no', user: $user);
		$judged = $acts->recordAdmissibility(caseId: 'c-1', judgement: ['verdict' => 'admissible', 'reason' => '', 'user' => $user]);

		self::assertSame(
			expected: [[Http::STATUS_INTERNAL_SERVER_ERROR, 'refusal-failed'], [Http::STATUS_INTERNAL_SERVER_ERROR, 'admissibility-failed']],
			actual: [[$refused->getStatus(), $refused->getData()['error']], [$judged->getStatus(), $judged->getData()['error']]]
		);
	}//end testAFailedRefusalAndAFailedVerdictAreLogged500s()
}//end class
