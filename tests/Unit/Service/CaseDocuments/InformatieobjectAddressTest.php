<?php

/**
 * Tests for InformatieobjectAddress.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseDocuments
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/inbound-mail-files-the-message-on-its-case/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDocuments;

use OCA\Dossiq\Service\CaseDocuments\InformatieobjectAddress;
use OCA\Dossiq\Service\SettingsService;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;

/**
 * The address names OpenRegister's object route with the register, the informatieobject schema and the id.
 *
 * @spec openspec/changes/inbound-mail-files-the-message-on-its-case/tasks.md
 */
class InformatieobjectAddressTest extends TestCase {

	/**
	 * An id becomes the object's absolute address; no id, no address.
	 *
	 * @return void
	 */
	public function testTheAddressEndsInTheId(): void {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ['register' => '27', 'dossier_informatieobject_schema' => '58'][$key] ?? ''
		);
		$urls = $this->createMock(originalClassName: IURLGenerator::class);
		$urls->expects(self::once())->method('linkToRouteAbsolute')
			->with('openregister.objects.show', ['register' => '27', 'schema' => '58', 'id' => 'io-1'])
			->willReturn('http://nc/index.php/apps/openregister/api/objects/27/58/io-1');

		$addresses = new InformatieobjectAddress(settingsService: $settings, urls: $urls);

		self::assertSame(expected: 'http://nc/index.php/apps/openregister/api/objects/27/58/io-1', actual: $addresses->forId(id: 'io-1'));
		self::assertSame(expected: '', actual: $addresses->forId(id: ''));
	}//end testTheAddressEndsInTheId()
}//end class
