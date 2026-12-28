<?php

/**
 * Unit tests for FindingOnCase.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Finding
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Finding;

use InvalidArgumentException;
use OCA\Dossiq\Service\Finding\FindingOnCase;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A finding is read only on its own case; the approving role comes from the case type.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Finding\FindingOnCase::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\CaseRegisterReads::class)]
class FindingOnCaseTest extends TestCase {

	/**
	 * The reader over a fake register.
	 *
	 * @param array<string, array<string, mixed>> $byId The stored objects by id.
	 *
	 * @return FindingOnCase
	 */
	private function reader(array $byId): FindingOnCase {
		$objects = new class ($byId) {
			/**
			 * Constructor.
			 *
			 * @param array<string, array<string, mixed>> $byId The objects.
			 */
			public function __construct(public array $byId) {
			}

			/**
			 * Stand-in for find().
			 *
			 * @param string $id      The id.
			 * @param mixed  $options The options.
			 *
			 * @return array<string, mixed>|null
			 */
			public function find(string $id, mixed $options = null): ?array {
				return $this->byId[$id] ?? null;
			}
		};
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnMap([['case_schema', '', 'case'], ['case_type_schema', '', 'caseType']]);

		return new FindingOnCase(settingsService: $settings);
	}

	/**
	 * The case, its type and the finding come back together.
	 *
	 * @return void
	 */
	public function testReadsTheFindingWithItsCaseAndType(): void {
		$read = $this->reader(
			[
				'case-1' => ['id' => 'case-1', 'caseType' => 'type-1'],
				'type-1' => ['id' => 'type-1', 'findingApproval' => ['genericRole' => 'coordinator']],
				'finding-1' => ['id' => 'finding-1', 'case' => 'case-1', 'verdict' => 'upheld'],
			]
		)->read(caseId: 'case-1', findingId: 'finding-1');

		self::assertSame('type-1', $read['caseType']['id']);
		self::assertSame('upheld', $read['finding']['verdict']);
	}

	/**
	 * Another case's finding is refused.
	 *
	 * @return void
	 */
	public function testAnotherCasesFindingIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->reader(
			[
				'case-1' => ['id' => 'case-1', 'caseType' => 'type-1'],
				'finding-2' => ['id' => 'finding-2', 'case' => 'case-2'],
			]
		)->read(caseId: 'case-1', findingId: 'finding-2');
	}

	/**
	 * The approving role is read from the case type, and empty without one.
	 *
	 * @return void
	 */
	public function testApprovingRoleIsReadFromTheCaseType(): void {
		$reader = $this->reader([]);
		self::assertSame('coordinator', $reader->approvingRole(caseType: ['findingApproval' => ['genericRole' => ' coordinator ']]));
		self::assertSame('', $reader->approvingRole(caseType: ['findingApproval' => 'coordinator']));
		self::assertSame('', $reader->approvingRole(caseType: []));
	}
}
