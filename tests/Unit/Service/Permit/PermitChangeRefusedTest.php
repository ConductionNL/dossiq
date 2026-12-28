<?php

/**
 * A refused permit change carries its reason as the message and its detail apart.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Permit;

use OCA\Dossiq\Service\Permit\PermitChangeRefused;
use PHPUnit\Framework\TestCase;

class PermitChangeRefusedTest extends TestCase {

	public function testTheReasonIsTheMessageAndTheDetailStaysSeparate(): void {
		$refused = new PermitChangeRefused('plate-invalid', 'The plate must be six characters.');

		$this->assertSame('plate-invalid', $refused->getReason());
		$this->assertSame('plate-invalid', $refused->getMessage());
		$this->assertSame('The plate must be six characters.', $refused->getDetail());
	}
}
