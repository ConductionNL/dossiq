<?php

/**
 * Dossiq ConsultationAccessTest.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Consultation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Consultation;

use OCA\Dossiq\Service\Consultation\ConsultationAccess;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The result of one consultation authorization attempt.
 *
 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-04
 */
#[CoversClass(ConsultationAccess::class)]
class ConsultationAccessTest extends TestCase {

	/**
	 * By default the attempt is authorized and carries no consultation.
	 *
	 * @return void
	 */
	public function testTheDefaultIsAuthorizedAndEmpty(): void {
		$access = new ConsultationAccess();

		self::assertNull($access->error);
		self::assertSame(expected: [], actual: $access->consultation);
	}//end testTheDefaultIsAuthorizedAndEmpty()

	/**
	 * A denial carries its response, an authorization the consultation it resolved.
	 *
	 * @return void
	 */
	public function testItCarriesTheDenialOrTheConsultation(): void {
		$denial = new JSONResponse(['message' => 'Forbidden'], Http::STATUS_FORBIDDEN);

		self::assertSame(expected: $denial, actual: (new ConsultationAccess(error: $denial))->error);
		self::assertSame(expected: ['id' => 'c-1'], actual: (new ConsultationAccess(consultation: ['id' => 'c-1']))->consultation);
	}//end testItCarriesTheDenialOrTheConsultation()
}//end class
