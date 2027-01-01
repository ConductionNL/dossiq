<?php

/**
 * A template activation resolves status names to the ids created for a case type.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\TemplateLibrary;

use OCA\Dossiq\Service\TemplateLibrary\TemplateActivation;
use PHPUnit\Framework\TestCase;
use stdClass;

class TemplateActivationTest extends TestCase {

	public function testStatusIdResolvesATrimmedNameAndIsEmptyForAnUnknownOne(): void {
		$activation = new TemplateActivation(new stdClass(), 'reg', 'ct1', ['Intake' => 's1']);

		$this->assertSame('s1', $activation->statusId('  Intake '));
		$this->assertSame('', $activation->statusId('Closed'));
		$this->assertSame('', $activation->statusId(null));
	}

	public function testWithStatusIdsReturnsACopyAndLeavesTheOriginalUntouched(): void {
		$service = new stdClass();
		$original = new TemplateActivation($service, 'reg', 'ct1');
		$copy = $original->withStatusIds(['Intake' => 's1']);

		$this->assertNotSame($original, $copy);
		$this->assertSame('', $original->statusId('Intake'));
		$this->assertSame('s1', $copy->statusId('Intake'));
		$this->assertSame($service, $copy->objectService);
		$this->assertSame('reg', $copy->register);
		$this->assertSame('ct1', $copy->caseTypeId);
	}
}
