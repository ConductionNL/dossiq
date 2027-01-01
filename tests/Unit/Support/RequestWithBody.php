<?php

/**
 * An IRequest that also declares getContent(), for tests of the JSON-body path.
 *
 * Nextcloud's shipped OCP IRequest stub omits getContent(), which the real request has. PHPUnit 12
 * removed addMethods(), so a test double that needs the method mocks this interface instead.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Support
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec none, test support
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Support;

use OCP\IRequest;

interface RequestWithBody extends IRequest {

	/**
	 * The raw request body.
	 *
	 * @return string|resource
	 */
	public function getContent();
}//end interface
