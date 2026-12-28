<?php

/**
 * The standard protocol paths recognise the API roots other systems call, with or without the app prefix.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Middleware\Support;

use OCA\Dossiq\Middleware\Support\StandardProtocolPaths;
use PHPUnit\Framework\TestCase;

class StandardProtocolPathsTest extends TestCase {

	public function testThePrefixOfTheAppIsStrippedFromAPath(): void {
		$paths = new StandardProtocolPaths();

		$this->assertSame('/api/zgw/zaken', $paths->appRelative('/index.php/apps/dossiq/api/zgw/zaken'));
		$this->assertSame('/api/zgw/zaken', $paths->appRelative('api/zgw/zaken'));
	}

	public function testEveryStandardProtocolRootMatches(): void {
		$paths = new StandardProtocolPaths();

		foreach (['/api/zgw/zaken/v1', '/api/stuf/bg', '/api/federation/x', '/api/public/federation/x', '/api/health', '/api/metrics'] as $path) {
			$this->assertTrue($paths->matches($path), $path);
			$this->assertTrue($paths->matches('/apps/dossiq' . $path), $path);
		}
	}

	public function testOtherPathsDoNotMatch(): void {
		$paths = new StandardProtocolPaths();

		foreach (['/api/cases', '/api/healthy', '/api/metrics/extra', '/api/zgwx/', '/other/api/zgw/x', ''] as $path) {
			$this->assertFalse($paths->matches($path), $path);
		}
	}
}
