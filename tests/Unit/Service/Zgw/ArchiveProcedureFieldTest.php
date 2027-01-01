<?php

/**
 * An archive-procedure field names its ZGW path and says whether it carries a value.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\Zgw\ArchiveProcedureField;
use PHPUnit\Framework\TestCase;

class ArchiveProcedureFieldTest extends TestCase {

	public function testThePathIsPrefixedWithTheProcedureObject(): void {
		$this->assertSame('brondatumArchiefprocedure.datumkenmerk', (new ArchiveProcedureField('datumkenmerk', 'x'))->path());
	}

	public function testAFieldIsFilledOnlyWhenItsValueIsNotEmpty(): void {
		$this->assertTrue((new ArchiveProcedureField('afleidingswijze', 'afgehandeld'))->isFilled());
		$this->assertTrue((new ArchiveProcedureField('afleidingswijze', '0'))->isFilled());
		$this->assertFalse((new ArchiveProcedureField('afleidingswijze', ''))->isFilled());
	}
}
