<?php

/**
 * AssessmentActs refusal and invalid-input tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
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
 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\AssessmentActs;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\DocumentAssessmentServiceInterface;
use OCP\AppFramework\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A refused and an invalid bulk write.
 */
#[CoversClass(\OCA\Dossiq\Controller\Support\AssessmentActs::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
final class AssessmentActsCoverageTest extends TestCase {

	/**
	 * A refusal answers its rule, code and own status.
	 *
	 * @return void
	 */
	public function testARefusalAnswersItsRuleAndStatus(): void {
		$service = $this->createMock(originalClassName: DocumentAssessmentServiceInterface::class);
		$service->method('bulkUpsert')->willThrowException(
			new RefusedException(rule: 'case-closed', sentence: 'Closed.', status: RefusedException::STATUS_FORBIDDEN)
		);

		$response = (new AssessmentActs(assessmentService: $service))->bulkUpsert(caseId: 'c-1', assessments: []);

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'case-closed', 'message' => 'case_closed'], actual: $response->getData());
	}//end testARefusalAnswersItsRuleAndStatus()

	/**
	 * An invalid assessment list answers 400 with the service's message.
	 *
	 * @return void
	 */
	public function testAnInvalidListIs400(): void {
		$service = $this->createMock(originalClassName: DocumentAssessmentServiceInterface::class);
		$service->expects($this->once())
			->method('bulkUpsert')
			->with('c-1', [['documentRef' => '']])
			->willThrowException(new RuntimeException('assessments must be a list'));

		$response = (new AssessmentActs(assessmentService: $service))->bulkUpsert(caseId: 'c-1', assessments: [['documentRef' => '']]);

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'assessments must be a list'], actual: $response->getData());
	}//end testAnInvalidListIs400()
}//end class
