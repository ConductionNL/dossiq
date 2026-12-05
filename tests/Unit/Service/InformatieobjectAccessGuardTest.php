<?php

/**
 * InformatieobjectAccessGuard Unit Tests
 *
 * Exercises what is left of the guard once reads are OpenRegister's: the
 * vertrouwelijkheidaanduiding ordinals (fail-closed on unknown levels) and
 * the upload's more-restrictive-only rule. Who may read a document is the
 * schema's declared classification, tested in DocumentClearanceDeclarationTest
 * and live.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/document-zaakdossier/tasks.md#T03
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\InformatieobjectAccessGuard;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for InformatieobjectAccessGuard.
 *
 * @covers \OCA\Dossiq\Service\InformatieobjectAccessGuard
 */
class InformatieobjectAccessGuardTest extends TestCase {

	/**
	 * Guard under test.
	 *
	 * @var InformatieobjectAccessGuard
	 */
	private InformatieobjectAccessGuard $guard;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->guard = new InformatieobjectAccessGuard();

	}//end setUp()

	/**
	 * ordinalOf returns the hierarchy index and fails closed on unknown levels.
	 *
	 * @return void
	 */
	public function testOrdinalOfFailsClosedOnUnknown(): void {
		$this->assertSame(0, $this->guard->ordinalOf('openbaar'));
		$this->assertSame(2, $this->guard->ordinalOf('intern'));
		$this->assertSame(7, $this->guard->ordinalOf('zeer_geheim'));
		// Unknown / empty maps to the highest ordinal (most restrictive).
		$this->assertSame(7, $this->guard->ordinalOf('bogus'));
		$this->assertSame(7, $this->guard->ordinalOf(''));

	}//end testOrdinalOfFailsClosedOnUnknown()

	/**
	 * isClassificationAllowed permits equal/more-restrictive but not less.
	 *
	 * @return void
	 */
	public function testIsClassificationAllowedMoreRestrictiveOnly(): void {
		// Default = intern.
		$this->assertTrue($this->guard->isClassificationAllowed('intern', 'intern'));
		$this->assertTrue($this->guard->isClassificationAllowed('intern', 'geheim'));
		$this->assertFalse($this->guard->isClassificationAllowed('intern', 'openbaar'));
		// Empty requested falls back to allowed (use default).
		$this->assertTrue($this->guard->isClassificationAllowed('intern', ''));

	}//end testIsClassificationAllowedMoreRestrictiveOnly()
}//end class
