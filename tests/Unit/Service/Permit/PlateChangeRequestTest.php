<?php

/**
 * A plate change request is usable only with a subject, a permit and a six-character plate.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Permit;

use OCA\Dossiq\Service\Permit\PlateChangeRequest;
use PHPUnit\Framework\TestCase;

class PlateChangeRequestTest extends TestCase {

	public function testAWellFormedRequestIsUsable(): void {
		$this->assertTrue((new PlateChangeRequest('subj-1', 'permit-1', 'AB12CD'))->isUsable());
	}

	public function testABlankSubjectOrPermitMakesItUnusable(): void {
		$this->assertFalse((new PlateChangeRequest('  ', 'permit-1', 'AB12CD'))->isUsable());
		$this->assertFalse((new PlateChangeRequest('subj-1', '', 'AB12CD'))->isUsable());
	}

	public function testAPlateThatIsNotSixUppercaseCharactersMakesItUnusable(): void {
		foreach (['AB12C', 'AB12CDE', 'ab12cd', 'AB-2CD', ''] as $plate) {
			$this->assertFalse((new PlateChangeRequest('subj-1', 'permit-1', $plate))->isUsable(), $plate);
		}
	}

	public function testOnlyTheSubjectWhoHoldsThePermitMayChangeIt(): void {
		$request = new PlateChangeRequest('subj-1', 'permit-1', 'AB12CD');

		$this->assertTrue($request->isHeldBySubject(['portalSubject' => 'subj-1']));
		$this->assertFalse($request->isHeldBySubject(['portalSubject' => 'subj-2']));
		$this->assertFalse($request->isHeldBySubject([]));
		$this->assertFalse($request->isHeldBySubject(null));
	}
}
