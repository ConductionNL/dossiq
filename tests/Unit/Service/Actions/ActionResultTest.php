<?php

/**
 * An action result reports ok, plus its error and data only when it has them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Actions;

use OCA\Dossiq\Service\Actions\ActionResult;
use PHPUnit\Framework\TestCase;

class ActionResultTest extends TestCase {

	public function testASuccessWithoutDataIsJustOk(): void {
		$this->assertSame(['ok' => true], (new ActionResult(true))->toArray());
	}

	public function testAFailureCarriesItsError(): void {
		$this->assertSame(['ok' => false, 'error' => 'mail_down'], (new ActionResult(false, 'mail_down'))->toArray());
	}

	public function testDataIsReportedButCaseChangesStayInternal(): void {
		$result = new ActionResult(true, null, ['id' => 't1'], ['status' => 'open']);

		$this->assertSame(['ok' => true, 'data' => ['id' => 't1']], $result->toArray());
		$this->assertSame(['status' => 'open'], $result->caseChanges);
	}
}
