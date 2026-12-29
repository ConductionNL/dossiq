<?php

/**
 * A case that cannot be found is a refusal, never a null the caller forgets to check.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Service\Lifecycle
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Lifecycle;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Lifecycle\LoadsCaseOrRefuses;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Lifecycle\LoadsCaseOrRefuses::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
class LoadsCaseOrRefusesTest extends TestCase {

	/**
	 * A service over a store holding only case c1.
	 *
	 * @return object
	 */
	private static function service(): object {
		$store = new class () {
			public function loadCase(string $caseId): ?array {
				return ($caseId === 'c1' ? ['id' => 'c1', 'status' => 'open'] : null);
			}
		};

		return new class ($store) {
			use LoadsCaseOrRefuses;

			public function __construct(private readonly object $store) {
			}

			public function get(string $caseId): array {
				return $this->load(caseId: $caseId);
			}
		};
	}

	/**
	 * A stored case is returned as stored.
	 *
	 * @return void
	 */
	public function testAStoredCaseIsReturned(): void {
		$this->assertSame(['id' => 'c1', 'status' => 'open'], self::service()->get('c1'));
	}

	/**
	 * A missing case is refused as case-not-found with 422.
	 *
	 * @return void
	 */
	public function testAMissingCaseIsRefused(): void {
		try {
			self::service()->get('c2');
			$this->fail('A missing case must be refused.');
		} catch (RefusedException $refused) {
			$this->assertSame('case-not-found', $refused->getRule());
			$this->assertSame(RefusedException::STATUS_UNPROCESSABLE, $refused->getStatus());
		}
	}
}
