<?php

/**
 * Unit tests for AssessmentActs.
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

use OCA\Dossiq\Controller\Support\AssessmentActs;
use OCA\Dossiq\Kernel\Contracts\DisclosureDocumentAssessmentServiceInterface;
use OCP\AppFramework\Http;
use PHPUnit\Framework\TestCase;

/**
 * Tests the bulk write of a case's document assessments.
 */
final class AssessmentActsTest extends TestCase {

	/**
	 * An assessment the service did not store answers 422, so a status-only caller does not read success.
	 *
	 * @return void
	 */
	public function testAnUnstoredAssessmentIs422(): void {
		$service = $this->createMock(originalClassName: DisclosureDocumentAssessmentServiceInterface::class);
		$service->method('bulkUpsert')->willReturn(['stored' => 0, 'errors' => ['ground not on the list']]);

		$response = (new AssessmentActs(assessmentService: $service))->bulkUpsert(caseId: 'c-1', assessments: [['documentRef' => 'd-1']]);

		self::assertSame(expected: Http::STATUS_UNPROCESSABLE_ENTITY, actual: $response->getStatus());
	}//end testAnUnstoredAssessmentIs422()
}//end class
