<?php

/**
 * StoredZgwWireNames unit tests
 *
 * The repair step that gives stored ZGW mappings back their ZGW field names:
 * only a changed mapping is saved, an absent or unreadable one is skipped, and
 * one mapping that throws is reported while the others are still restored.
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
 * @spec openspec/specs/zgw-api-mapping/spec.md#requirement-bidirectional-mapping-must-support-both-inbound-and-outbound-transformations
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair\Support;

use OCA\Dossiq\Kernel\Contracts\ZgwMappingServiceInterface;
use OCA\Dossiq\Repair\Support\StoredZgwWireNames;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests for StoredZgwWireNames.
 */
#[CoversClass(\OCA\Dossiq\Repair\Support\StoredZgwWireNames::class)]
#[UsesClass(\OCA\Dossiq\Repair\Support\ZgwWireNames::class)]
class StoredZgwWireNamesTest extends TestCase {

	/**
	 * A translated mapping is saved under its ZGW names and the count is reported.
	 *
	 * @return void
	 */
	public function testRenamedMappingsAreSavedAndCounted(): void {
		$stored = [
			'zaak' => [
				'zgwResource' => 'zaak',
				'propertyMapping' => ['caseType' => '{{ caseType }}', 'identificatie' => '{{ identifier }}'],
			],
			'result' => [
				'zgwResource' => 'result',
				'propertyMapping' => ['notes' => '{{ notes }}'],
			],
		];

		$service = $this->createMock(ZgwMappingServiceInterface::class);
		$service->method('hasMapping')->willReturn(true);
		$service->method('getMapping')->willReturnCallback(static fn (string $key): ?array => $stored[$key]);

		$saved = [];
		$service->expects($this->exactly(2))->method('saveMapping')->willReturnCallback(
			static function (string $resourceKey, array $config) use (&$saved): void {
				$saved[$resourceKey] = $config;
			}
		);

		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('warning');
		$output->expects($this->once())->method('info')
			->with('Restored the ZGW field names of 2 stored ZGW mapping(s).');

		(new StoredZgwWireNames(zgwMappingService: $service))->restoreAll(resourceKeys: ['zaak', 'result'], output: $output);

		$this->assertSame(
			['zaaktype' => '{{ caseType }}', 'identificatie' => '{{ identifier }}'],
			$saved['zaak']['propertyMapping']
		);
		$this->assertSame(['toelichting' => '{{ notes }}'], $saved['result']['propertyMapping']);
	}//end testRenamedMappingsAreSavedAndCounted()

	/**
	 * An absent mapping, a mapping that reads as null and one already in ZGW form are left alone, silently.
	 *
	 * @return void
	 */
	public function testUnchangedAbsentAndEmptyMappingsAreNotSaved(): void {
		$service = $this->createMock(ZgwMappingServiceInterface::class);
		$service->method('hasMapping')->willReturnCallback(static fn (string $key): bool => $key !== 'absent');
		$service->method('getMapping')->willReturnCallback(
			static fn (string $key): ?array => match ($key) {
				'empty' => null,
				default => ['zgwResource' => 'zaak', 'propertyMapping' => ['zaaktype' => '{{ caseType }}']],
			}
		);
		$service->expects($this->never())->method('saveMapping');

		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');
		$output->expects($this->never())->method('warning');

		(new StoredZgwWireNames(zgwMappingService: $service))->restoreAll(
			resourceKeys: ['absent', 'empty', 'zaak'],
			output: $output
		);
	}//end testUnchangedAbsentAndEmptyMappingsAreNotSaved()

	/**
	 * A mapping that throws is reported as a warning and the next one is still restored.
	 *
	 * @return void
	 */
	public function testAFailingMappingIsReportedAndTheRestContinue(): void {
		$service = $this->createMock(ZgwMappingServiceInterface::class);
		$service->method('hasMapping')->willReturn(true);
		$service->method('getMapping')->willReturnCallback(
			static function (string $key): array {
				if ($key === 'broken') {
					throw new RuntimeException('unreadable');
				}

				return ['zgwResource' => 'result', 'propertyMapping' => ['notes' => 'x']];
			}
		);
		$service->expects($this->once())->method('saveMapping')->with('result', $this->anything());

		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')
			->with('Could not restore the ZGW field names of the broken mapping: unreadable');
		$output->expects($this->once())->method('info')
			->with('Restored the ZGW field names of 1 stored ZGW mapping(s).');

		(new StoredZgwWireNames(zgwMappingService: $service))->restoreAll(resourceKeys: ['broken', 'result'], output: $output);
	}//end testAFailingMappingIsReportedAndTheRestContinue()
}//end class
