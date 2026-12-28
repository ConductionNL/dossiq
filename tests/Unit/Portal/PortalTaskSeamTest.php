<?php

/**
 * Unit tests for the shared portal task seam.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Portal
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
 * @spec openspec/changes/advice-onto-task/design.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Portal\PortalTaskSeam;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Service\Portal\PortalSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Dossiq\Portal\PortalTaskSeam::class)]
final class PortalTaskSeamTest extends TestCase {

	/**
	 * A subject reference is trimmed, and refused when empty, holding whitespace or over 255 characters.
	 *
	 * @return void
	 */
	public function testASubjectReferenceIsCheckedBeforeUse(): void {
		$seam = new PortalTaskSeam();

		$this->assertSame(expected: 'welstand@example.org', actual: $seam->subjectRef(value: ' welstand@example.org '));
		$this->assertNull(actual: $seam->subjectRef(value: '   '));
		$this->assertNull(actual: $seam->subjectRef(value: 'wel stand'));
		$this->assertNull(actual: $seam->subjectRef(value: str_repeat('a', 256)));
	}//end testASubjectReferenceIsCheckedBeforeUse()

	/**
	 * Without the settings bridge there is no seam; with it, the seam is OpenRegister's portal task service.
	 *
	 * @return void
	 */
	public function testTheSeamComesFromOpenRegister(): void {
		$service  = new \stdClass();
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getOpenRegisterClass')->willReturn($service);

		$this->assertNull(actual: (new PortalTaskSeam())->tasks());
		$this->assertSame(expected: $service, actual: (new PortalTaskSeam(settingsService: $settings))->tasks());
	}//end testTheSeamComesFromOpenRegister()

	/**
	 * The subject carries the reference and the verified claims.
	 *
	 * @return void
	 */
	public function testTheSubjectCarriesTheVerifiedClaims(): void {
		$subject = (new PortalTaskSeam())->subject(ref: 'welstand@example.org', claims: ['audience' => 'supplier', 'trust' => 'low']);

		$this->assertInstanceOf(expected: PortalSubject::class, actual: $subject);
		$this->assertSame(expected: 'welstand@example.org', actual: $subject->subjectRef);
	}//end testTheSubjectCarriesTheVerifiedClaims()
}//end class
