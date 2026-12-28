<?php

/**
 * SubstitutionAuditService lookup edge tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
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
 * @spec openspec/specs/handler-vervanging-waarneming/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\SubstitutionAuditService;
use OCA\Dossiq\Service\SubstitutionService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The actions of a substitution: nothing without an id, a store or an absentee; stray entries skipped.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\SubstitutionAuditService::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class SubstitutionAuditServiceCoverageTest extends TestCase {

	/**
	 * The audit service over an object service and configuration.
	 *
	 * @param object|null           $objectService The object service.
	 * @param array<string, string> $config        The config values.
	 *
	 * @return SubstitutionAuditService The service.
	 */
	private function service(
		?object $objectService,
		array $config = ['register' => '1', 'substitution_schema' => '2', 'case_schema' => '3'],
	): SubstitutionAuditService {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key, string $default = ''): string => ($config[$key] ?? $default));

		return new SubstitutionAuditService(
			settingsService: $settings,
			substitutionService: $this->createMock(originalClassName: SubstitutionService::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
	}//end service()

	/**
	 * An object service holding substitutions by id and returning the given cases on search.
	 *
	 * @param array<string, array<string, mixed>> $substitutions The substitutions.
	 * @param array<int, array<string, mixed>>    $cases         The cases.
	 *
	 * @return object The object service.
	 */
	private static function objects(array $substitutions, array $cases): object {
		return new class ($substitutions, $cases) {
			/**
			 * The queries searched.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $queries = [];

			/**
			 * Constructor.
			 *
			 * @param array<string, array<string, mixed>> $substitutions The substitutions.
			 * @param array<int, array<string, mixed>>    $cases         The cases.
			 */
			public function __construct(private array $substitutions, private array $cases) {
			}

			/**
			 * One object by id.
			 *
			 * @param string $id      The id.
			 * @param mixed  $options Ignored.
			 *
			 * @return array<string, mixed>|null The object.
			 */
			public function find(string $id, mixed $options = null): ?array {
				return ($this->substitutions[$id] ?? null);
			}

			/**
			 * The cases.
			 *
			 * @param array<string, mixed> $query The query.
			 *
			 * @return array<int, array<string, mixed>> The cases.
			 */
			public function searchObjects(array $query): array {
				$this->queries[] = $query;

				return $this->cases;
			}
		};
	}//end objects()

	/**
	 * No id, no store, no substitution or no absentee: no actions, and no case search.
	 *
	 * @return void
	 */
	public function testNothingToLookUpGivesNoActions(): void {
		$objects = self::objects(substitutions: ['sub-blank' => ['id' => 'sub-blank']], cases: [['id' => 'c1']]);

		self::assertSame(expected: [], actual: $this->service(objectService: $objects)->getActionsForSubstitution(substitutionId: ''));
		self::assertSame(expected: [], actual: $this->service(objectService: null)->getActionsForSubstitution(substitutionId: 'sub-1'));
		$unconfigured = $this->service(objectService: $objects, config: ['register' => '1']);
		self::assertSame(expected: [], actual: $unconfigured->getActionsForSubstitution(substitutionId: 'sub-1'));
		self::assertSame(expected: [], actual: $this->service(objectService: $objects)->getActionsForSubstitution(substitutionId: 'sub-missing'));
		self::assertSame(expected: [], actual: $this->service(objectService: $objects)->getActionsForSubstitution(substitutionId: 'sub-blank'));
		self::assertSame(expected: [], actual: $objects->queries, message: 'no case search without an absentee');
	}//end testNothingToLookUpGivesNoActions()

	/**
	 * Activity stored as a list is read as is; entries that are not records are skipped.
	 *
	 * @return void
	 */
	public function testActivityAsAListAndStrayEntries(): void {
		$cases = [
			[
				'uuid' => 'case-u',
				'title' => 'Bezwaar',
				'activity' => [
					'not an entry',
					['substitutionId' => 'sub-1', 'timestamp' => '2026-07-02', 'action' => 'later'],
					['substitutionId' => 'sub-1', 'timestamp' => '2026-07-01', 'action' => 'earlier'],
				],
			],
		];
		$objects = self::objects(substitutions: ['sub-1' => ['id' => 'sub-1', 'absentee' => 'jan']], cases: $cases);

		$actions = $this->service(objectService: $objects)->getActionsForSubstitution(substitutionId: 'sub-1');

		self::assertSame(expected: ['earlier', 'later'], actual: array_column($actions, 'action'));
		self::assertSame(expected: ['case-u', 'case-u'], actual: array_column($actions, 'caseId'));
		self::assertSame(expected: 'Bezwaar', actual: $actions[0]['caseTitle']);
		self::assertSame(expected: 'jan', actual: $objects->queries[0]['assignee']);
	}//end testActivityAsAListAndStrayEntries()
}//end class
