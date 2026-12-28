<?php

/**
 * IntakeCaseTypes::startable() unit tests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Intake;

use OCA\Dossiq\Service\Intake\IntakeCaseTypes;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Intake\IntakeCaseTypes::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class IntakeCaseTypesStartableTest extends TestCase {

	/**
	 * A resolver over an object service answering these case type rows, or failing.
	 *
	 * @param array<int, array<string, mixed>>|null $rows The rows; null makes the search fail.
	 *
	 * @return IntakeCaseTypes
	 */
	private function resolver(?array $rows): IntakeCaseTypes {
		$settings = ['register' => '3', 'case_type_schema' => '7'];
		$settingsService = $this->createMock(originalClassName: SettingsService::class);
		$settingsService->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ($settings[$key] ?? $default)
		);

		$objects = new class ($rows) {
			/**
			 * @param array<int, array<string, mixed>>|null $rows The rows.
			 */
			public function __construct(private ?array $rows) {
			}

			/**
			 * @param array<string, mixed> $query         The query.
			 * @param bool                 $_rbac         Whether RBAC applies.
			 * @param bool                 $_multitenancy Whether multitenancy applies.
			 *
			 * @return array<int, array<string, mixed>> The rows.
			 */
			public function searchObjects(array $query, bool $_rbac = true, bool $_multitenancy = true): array {
				if ($this->rows === null) {
					throw new RuntimeException('store down');
				}

				return $this->rows;
			}
		};
		$settingsService->method('getObjectService')->willReturn($objects);

		return new IntakeCaseTypes(settingsService: $settingsService, logger: $this->createMock(originalClassName: LoggerInterface::class));
	}//end resolver()

	/**
	 * Only the current version of each type that declares a start with a label is startable.
	 *
	 * @return void
	 */
	public function testOnlyTheCurrentVersionOfADeclaredStartIsStartable(): void {
		$start = ['label' => 'Parkeervergunning aanvragen', 'summary' => 'Voor bewoners.'];
		$rows = [
			['id' => 'v1', 'identifier' => 'parkeervergunning-bewoners', 'portalStart' => $start, 'supersededBy' => 'v2'],
			['id' => 'v2', 'identifier' => 'parkeervergunning-bewoners', 'portalStart' => $start],
			['id' => 'melding', 'identifier' => 'melding-openbare-ruimte'],
			['id' => 'leeg', 'identifier' => 'zonder-label', 'portalStart' => ['label' => ' ']],
		];

		$startable = $this->resolver(rows: $rows)->startable();

		$this->assertSame(expected: ['v2'], actual: array_column(array: $startable, column_key: 'id'));
	}//end testOnlyTheCurrentVersionOfADeclaredStartIsStartable()

	/**
	 * A store that fails is not read as "nothing to start": the error surfaces.
	 *
	 * @return void
	 */
	public function testAFailingStoreIsNotHiddenAsNoStarts(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->resolver(rows: null)->startable();
	}//end testAFailingStoreIsNotHiddenAsNoStarts()
}//end class
