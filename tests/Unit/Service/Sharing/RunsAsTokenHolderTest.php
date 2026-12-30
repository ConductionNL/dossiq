<?php

/**
 * A token holder's operation runs as the system when the object service can, and plainly otherwise.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Service\Sharing
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/specs/federated-case-collaboration/spec.md#a-remote-org-posts-an-activity-entry-via-its-scoped-token
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Sharing;

use OCA\Dossiq\Service\Sharing\RunsAsTokenHolder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\Sharing\RunsAsTokenHolder::class)]
class RunsAsTokenHolderTest extends TestCase {

	/**
	 * A service over the given object service.
	 *
	 * @param object $objectService The object service.
	 *
	 * @return object
	 */
	private static function service(object $objectService): object {
		return new class ($objectService) {
			use RunsAsTokenHolder;

			public function __construct(private readonly object $objectService) {
			}
		};
	}

	/**
	 * An object service with runAsSystem runs the operation through it.
	 *
	 * @return void
	 */
	public function testRunsThroughRunAsSystemWhenAvailable(): void {
		$objectService = new class () {
			public int $calls = 0;

			public function runAsSystem(callable $operation): mixed {
				$this->calls++;
				return 'system:'.$operation();
			}
		};

		$this->assertSame('system:posted', self::service($objectService)->runAsTokenHolder(static fn (): string => 'posted'));
		$this->assertSame(1, $objectService->calls);
	}

	/**
	 * Without runAsSystem the operation runs as is.
	 *
	 * @return void
	 */
	public function testRunsPlainlyWithoutRunAsSystem(): void {
		$this->assertSame('posted', self::service(new class () {
		})->runAsTokenHolder(static fn (): string => 'posted'));
	}
}
