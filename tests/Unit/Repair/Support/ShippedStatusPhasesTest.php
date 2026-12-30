<?php

/**
 * ShippedStatusPhases unreadable-register tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/process-mining/spec.md#requirement-an-existing-install-gets-the-shipped-phases
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair\Support;

use OCA\Dossiq\Repair\Support\ShippedStatusPhases;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A register that is missing or not JSON yields no phases.
 */
#[CoversClass(\OCA\Dossiq\Repair\Support\ShippedStatusPhases::class)]
final class ShippedStatusPhasesTest extends TestCase {

	/**
	 * A missing register file has no phases.
	 *
	 * @return void
	 */
	public function testAMissingRegisterHasNoPhases(): void {
		$phases = new ShippedStatusPhases(registerFile: sys_get_temp_dir() . '/no-such-register-' . uniqid() . '.json', fragmentDir: sys_get_temp_dir());

		$this->assertSame([], $phases->bySlug());
	}//end testAMissingRegisterHasNoPhases()

	/**
	 * A register file that is not a JSON object has no phases.
	 *
	 * @return void
	 */
	public function testARegisterThatIsNotJsonHasNoPhases(): void {
		$file = (string)tempnam(sys_get_temp_dir(), 'ssp_');
		file_put_contents($file, '{broken');

		try {
			$this->assertSame([], (new ShippedStatusPhases(registerFile: $file, fragmentDir: sys_get_temp_dir()))->bySlug());
		} finally {
			unlink($file);
		}
	}//end testARegisterThatIsNotJsonHasNoPhases()
}//end class
