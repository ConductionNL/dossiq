<?php

/**
 * A child copy of a case type keeps its configuration while it points at another schema.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseType;

use OCA\Dossiq\Service\CaseType\CaseTypeChildCopy;
use OCA\Dossiq\Service\CaseType\CaseTypeCopyTarget;
use PHPUnit\Framework\TestCase;
use stdClass;

class CaseTypeChildCopyTest extends TestCase {

	public function testTheTargetMovesToTheOtherSchemaAndNothingElseChanges(): void {
		$service = new stdClass();
		$copy = new CaseTypeChildCopy(new CaseTypeCopyTarget($service, 'reg', 'status'), 'statusConfig', 'ct-new', ['s1' => 's2']);

		$moved = $copy->forSchema('role');

		$this->assertNotSame($copy, $moved);
		$this->assertSame('status', $copy->target->schema);
		$this->assertSame('role', $moved->target->schema);
		$this->assertSame($service, $moved->target->objectService);
		$this->assertSame('reg', $moved->target->register);
		$this->assertSame('statusConfig', $moved->configKey);
		$this->assertSame('ct-new', $moved->newCaseTypeId);
		$this->assertSame(['s1' => 's2'], $moved->statusMap);
	}
}
