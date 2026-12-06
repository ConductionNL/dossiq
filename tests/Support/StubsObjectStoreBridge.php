<?php

/**
 * Hands out one OpenRegisterBridge mock per ZgwService mock, for helpers that reach the object store through the bridge.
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
 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Support;

use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * ZGW helpers read OpenRegister's object store from `OpenRegisterBridge::objectService()` instead of
 * the ZGW service. A test that built its helpers over a ZgwService mock passes `bridgeOf($zgw)` as
 * `openRegister` and stubs `objectService` on it; the same ZgwService mock always gets the same bridge.
 *
 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
 */
trait StubsObjectStoreBridge {

	/**
	 * The bridge mock per ZgwService mock.
	 *
	 * @var \WeakMap<object, OpenRegisterBridge&MockObject>|null
	 */
	private ?\WeakMap $objectStoreBridges = null;

	/**
	 * The OpenRegisterBridge mock that goes with the given ZgwService mock.
	 *
	 * @param MockObject $zgw The ZgwService (or interface) mock the helpers were built over
	 *
	 * @return OpenRegisterBridge&MockObject
	 */
	protected function bridgeOf(MockObject $zgw): OpenRegisterBridge&MockObject {
		$this->objectStoreBridges ??= new \WeakMap();
		if (isset($this->objectStoreBridges[$zgw]) === false) {
			$this->objectStoreBridges[$zgw] = $this->createMock(originalClassName: OpenRegisterBridge::class);
		}

		return $this->objectStoreBridges[$zgw];
	}//end bridgeOf()
}//end trait
