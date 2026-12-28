<?php

/**
 * A folded API route carries an optional version segment; unfolding takes it off again.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Middleware\Support;

use OCA\Dossiq\Middleware\Support\ApiPathAliases;
use OCA\Dossiq\Middleware\Support\FoldedApiRoute;
use PHPUnit\Framework\TestCase;

class FoldedApiRouteTest extends TestCase {

	public function testOnlyARouteUnderTheFoldedPrefixIsFolded(): void {
		$folded = new FoldedApiRoute();

		$this->assertTrue($folded->isFolded(['url' => '/api{action}/cases']));
		$this->assertTrue($folded->isFolded(['url' => 'api{action}/cases']));
		$this->assertFalse($folded->isFolded(['url' => '/api/cases']));
		$this->assertFalse($folded->isFolded([]));
	}

	public function testFoldingAddsTheOptionalVersionVariableAndKeepsTheRest(): void {
		$route = (new FoldedApiRoute())->folded(['url' => '/api/cases', 'verb' => 'GET', 'requirements' => ['id' => '\d+'], 'defaults' => ['x' => 'y']]);

		$this->assertSame('/api{action}/cases', $route['url']);
		$this->assertSame('GET', $route['verb']);
		$this->assertSame(['id' => '\d+', ApiPathAliases::VERSION_VARIABLE => '(?:/v1)?'], $route['requirements']);
		$this->assertSame(['x' => 'y', ApiPathAliases::VERSION_VARIABLE => ''], $route['defaults']);
	}

	public function testFoldingARouteWithoutALeadingSlashKeepsItWithout(): void {
		$route = (new FoldedApiRoute())->folded(['url' => 'api/cases']);

		$this->assertSame('api{action}/cases', $route['url']);
	}

	public function testUnfoldingRestoresTheRouteAndDropsEmptyParts(): void {
		$folded = new FoldedApiRoute();
		$original = ['url' => '/api/cases', 'verb' => 'GET'];

		$this->assertSame($original, $folded->unfolded($folded->folded($original)));
	}

	public function testUnfoldingKeepsTheRoutesOwnRequirementsAndDefaults(): void {
		$folded = new FoldedApiRoute();
		$original = ['url' => '/api/cases/{id}', 'requirements' => ['id' => '\d+'], 'defaults' => ['x' => 'y']];

		$this->assertSame($original, $folded->unfolded($folded->folded($original)));
	}
}
