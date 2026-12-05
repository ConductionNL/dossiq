<?php

/**
 * Wires a ZgwRequestParts mock onto a ZgwService mock, one per service mock.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/zgw-service-split-by-concern/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Support;

use OCA\Dossiq\Service\Zgw\ZgwRequestParts;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * Callers read the request through `ZgwServiceInterface::requestParts()`; a test stubs
 * `body`, `baseUrl` or `replaceField` on the parts mock this trait hands out.
 *
 * @spec openspec/changes/zgw-service-split-by-concern/tasks.md
 */
trait StubsZgwRequestParts {

	/**
	 * The parts mock per service mock.
	 *
	 * @var \WeakMap<object, ZgwRequestParts&MockObject>|null
	 */
	private ?\WeakMap $requestPartsMocks = null;

	/**
	 * The ZgwRequestParts mock the given ZgwService mock answers from requestParts().
	 *
	 * @param MockObject $zgw The ZgwService (or interface) mock
	 *
	 * @return ZgwRequestParts&MockObject
	 */
	protected function partsOf(MockObject $zgw): ZgwRequestParts&MockObject {
		$this->requestPartsMocks ??= new \WeakMap();
		if (isset($this->requestPartsMocks[$zgw]) === false) {
			$parts = $this->createMock(originalClassName: ZgwRequestParts::class);
			$zgw->method(constraint: 'requestParts')->willReturn(value: $parts);
			$this->requestPartsMocks[$zgw] = $parts;
		}

		return $this->requestPartsMocks[$zgw];
	}//end partsOf()
}//end trait
