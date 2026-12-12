<?php

/**
 * A co-applicant named on the portal is seated on the received case.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\People
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-co-applicant-named-on-the-portal-is-seated-on-the-case-req-portal-032
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\People;

use OCA\Dossiq\Service\People\CoApplicantSeat;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for CoApplicantSeat.
 */
class CoApplicantSeatTest extends TestCase {

	/**
	 * The in-memory register.
	 *
	 * @var InMemoryRegister
	 */
	private InMemoryRegister $store;

	/**
	 * Messages logged, any level.
	 *
	 * @var array<int, string>
	 */
	private array $logged = [];

	/**
	 * The received joint case.
	 */
	private const CASE = [
		'id' => 'case-1',
		'caseType' => 'ct-joint',
		'portalSubject' => 'subject-ref-anna',
		'coApplicantSubject' => 'subject-ref-bram',
		'coApplicantName' => ' Bram de Vries ',
	];

	/**
	 * Seed the role types: a co-applicant one of another case type, an instance-wide one, and the case type's own.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = new InMemoryRegister();
		$co = ['name' => 'Mede-aanvrager', 'genericRole' => 'co_initiator'];
		$this->store->seed(schema: 'roleType', uuid: 'rt-other', row: $co + ['caseType' => 'ct-other']);
		$this->store->seed(schema: 'roleType', uuid: 'rt-any', row: $co);
		$this->store->seed(schema: 'roleType', uuid: 'rt-joint', row: $co + ['caseType' => 'ct-joint']);
		$stakeholder = ['name' => 'Belanghebbende', 'genericRole' => 'stakeholder', 'caseType' => 'ct-joint'];
		$this->store->seed(schema: 'roleType', uuid: 'rt-stakeholder', row: $stakeholder);
	}//end setUp()

	/**
	 * The named partner sits on the case type's own co-applicant role type, under the subject portaliq wrote.
	 *
	 * @return void
	 */
	public function testTheNamedPartnerIsSeatedOnTheCaseTypesRoleType(): void {
		$id = $this->seat()->seat(case: self::CASE);

		$roles = $this->store->all(schema: 'role');
		self::assertCount(expectedCount: 1, haystack: $roles);
		self::assertNotSame(expected: '', actual: $id);
		self::assertSame(expected: 'rt-joint', actual: $roles[0]['roleType']);
		self::assertSame(expected: 'case-1', actual: $roles[0]['case']);
		self::assertSame(expected: 'subject-ref-bram', actual: $roles[0]['portalSubject']);
		self::assertSame(expected: 'subject:subject-ref-bram', actual: $roles[0]['participant']);
		self::assertSame(expected: 'Bram de Vries', actual: $roles[0]['name']);
	}//end testTheNamedPartnerIsSeatedOnTheCaseTypesRoleType()

	/**
	 * A case type without a role type of its own uses the instance-wide one, and an unnamed partner gets the default name.
	 *
	 * @return void
	 */
	public function testACaseTypeWithoutItsOwnRoleTypeUsesTheInstanceWideOne(): void {
		$this->seat()->seat(case: ['caseType' => ['id' => 'ct-plain'], 'coApplicantName' => '   '] + self::CASE);

		$roles = $this->store->all(schema: 'role');
		self::assertSame(expected: 'rt-any', actual: $roles[0]['roleType']);
		self::assertSame(expected: CoApplicantSeat::DEFAULT_NAME, actual: $roles[0]['name']);
	}//end testACaseTypeWithoutItsOwnRoleTypeUsesTheInstanceWideOne()

	/**
	 * Hearing the receipt again finds the seat and writes nothing.
	 *
	 * @return void
	 */
	public function testASeatThatExistsIsNotWrittenAgain(): void {
		$first  = $this->seat()->seat(case: self::CASE);
		$second = $this->seat()->seat(case: self::CASE);

		self::assertSame(expected: $first, actual: $second);
		self::assertCount(expectedCount: 1, haystack: $this->store->all(schema: 'role'));
	}//end testASeatThatExistsIsNotWrittenAgain()

	/**
	 * Without any co-applicant role type nobody is seated, and the log says why.
	 *
	 * @return void
	 */
	public function testWithoutACoApplicantRoleTypeNobodyIsSeated(): void {
		unset($this->store->rows['roleType']['rt-any'], $this->store->rows['roleType']['rt-joint']);

		self::assertSame(expected: '', actual: $this->seat()->seat(case: ['caseType' => 'ct-plain'] + self::CASE));
		self::assertSame(expected: [], actual: $this->store->all(schema: 'role'));
		self::assertStringContainsString(needle: 'declares no co-applicant role type', haystack: implode("\n", $this->logged));
	}//end testWithoutACoApplicantRoleTypeNobodyIsSeated()

	/**
	 * A case that names nobody, or lacks its id or case type, writes nothing.
	 *
	 * @return void
	 */
	public function testACaseThatNamesNobodyWritesNothing(): void {
		self::assertSame(expected: '', actual: $this->seat()->seat(case: ['coApplicantSubject' => '  '] + self::CASE));
		self::assertSame(expected: '', actual: $this->seat()->seat(case: ['id' => ''] + self::CASE));
		self::assertSame(expected: '', actual: $this->seat()->seat(case: ['caseType' => ''] + self::CASE));
		self::assertSame(expected: '', actual: $this->seat(objectService: null)->seat(case: self::CASE));
		self::assertSame(expected: [], actual: $this->store->all(schema: 'role'));
	}//end testACaseThatNamesNobodyWritesNothing()

	/**
	 * The seat is written as the system and without RBAC: a resident's session may
	 * not write role rows, and the portal's anonymous evaluation scope outranks
	 * runAsSystem(), so only the bypass gets the row written on a portal filing.
	 *
	 * @return void
	 */
	public function testTheSeatIsWrittenAsTheSystem(): void {
		$store = new class extends InMemoryRegister {
			/**
			 * Whether the operation ran inside runAsSystem.
			 *
			 * @var bool
			 */
			public bool $asSystem = false;

			/**
			 * Saves made outside the system context.
			 *
			 * @var int
			 */
			public int $userSaves = 0;

			/**
			 * Saves made with RBAC applied.
			 *
			 * @var int
			 */
			public int $rbacSaves = 0;

			/**
			 * Run as the system.
			 *
			 * @param callable $operation The operation.
			 *
			 * @return mixed
			 */
			public function runAsSystem(callable $operation): mixed {
				$this->asSystem = true;
				try {
					return $operation();
				} finally {
					$this->asSystem = false;
				}
			}//end runAsSystem()

			/**
			 * Count a save outside the system context, then save.
			 *
			 * @param array<string, mixed> $object         The object.
			 * @param ObjectSaveOptions    $options        The target.
			 * @param bool                 $_rbac          Whether RBAC applies.
			 * @param bool                 $_multitenancy  Whether tenancy applies.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(
				array $object,
				ObjectSaveOptions $options = new ObjectSaveOptions(),
				bool $_rbac = true,
				bool $_multitenancy = true
			): array {
				if ($this->asSystem === false) {
					$this->userSaves++;
				}

				if ($_rbac === true) {
					$this->rbacSaves++;
				}

				return parent::saveObject(object: $object, options: $options, _rbac: $_rbac, _multitenancy: $_multitenancy);
			}//end saveObject()
		};
		$store->rows = $this->store->rows;

		$this->seat(objectService: $store)->seat(case: self::CASE);

		self::assertCount(expectedCount: 1, haystack: $store->all(schema: 'role'));
		self::assertSame(expected: 0, actual: $store->userSaves);
		self::assertSame(expected: 0, actual: $store->rbacSaves);
	}//end testTheSeatIsWrittenAsTheSystem()

	/**
	 * A store that throws leaves nothing seated and logs a warning instead of breaking the receipt.
	 *
	 * @return void
	 */
	public function testAFailingStoreSeatsNobodyAndSaysSo(): void {
		$store = new class extends InMemoryRegister {
			/**
			 * Refuse every save.
			 *
			 * @param array<string, mixed> $object         The object.
			 * @param ObjectSaveOptions    $options        The target.
			 * @param bool                 $_rbac          Whether RBAC applies.
			 * @param bool                 $_multitenancy  Whether tenancy applies.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(
				array $object,
				ObjectSaveOptions $options = new ObjectSaveOptions(),
				bool $_rbac = true,
				bool $_multitenancy = true
			): array {
				throw new RuntimeException('refused');
			}//end saveObject()
		};
		$store->rows = $this->store->rows;

		self::assertSame(expected: '', actual: $this->seat(objectService: $store)->seat(case: self::CASE));
		self::assertStringContainsString(needle: 'could not be seated', haystack: implode("\n", $this->logged));
	}//end testAFailingStoreSeatsNobodyAndSaysSo()

	/**
	 * The role type a guard asks about is the one seat() would use: the case type's own, else the instance-wide one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-case-type-declares-a-joint-filing-only-with-a-co-applicant-role-type-req-portal-033
	 */
	public function testRoleTypeOfAnswersTheCaseTypesOwnElseTheInstanceWideOne(): void {
		self::assertSame(expected: 'rt-joint', actual: $this->seat()->roleTypeOf(caseTypeId: 'ct-joint'));
		self::assertSame(expected: 'rt-any', actual: $this->seat()->roleTypeOf(caseTypeId: 'ct-plain'));

		unset($this->store->rows['roleType']['rt-any']);
		self::assertSame(expected: '', actual: $this->seat()->roleTypeOf(caseTypeId: 'ct-plain'));
	}//end testRoleTypeOfAnswersTheCaseTypesOwnElseTheInstanceWideOne()

	/**
	 * A blank case type, or no object service, answers no role type without searching.
	 *
	 * @return void
	 */
	public function testRoleTypeOfWithoutACaseTypeOrStoreAnswersNothing(): void {
		self::assertSame(expected: '', actual: $this->seat()->roleTypeOf(caseTypeId: '   '));
		self::assertSame(expected: '', actual: $this->seat(objectService: null)->roleTypeOf(caseTypeId: 'ct-joint'));
	}//end testRoleTypeOfWithoutACaseTypeOrStoreAnswersNothing()

	/**
	 * A row of another generic role that a store returns despite the filter is skipped, not taken as the case type's own.
	 *
	 * @return void
	 */
	public function testARowOfAnotherGenericRoleIsNeverTaken(): void {
		$store = new class extends InMemoryRegister {
			/**
			 * Answer every row of the schema, ignoring the filters.
			 *
			 * @param string               $register       The register.
			 * @param string               $schema         The schema.
			 * @param array<string, mixed> $filters        Ignored.
			 * @param bool                 $_rbac          Ignored.
			 * @param bool                 $_multitenancy  Ignored.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function searchObjectsBySlug(
				string $register,
				string $schema,
				array $filters = [],
				bool $_rbac = true,
				bool $_multitenancy = true,
			): array {
				return array_values($this->rows[$schema] ?? []);
			}//end searchObjectsBySlug()
		};
		$store->rows = $this->store->rows;
		unset($store->rows['roleType']['rt-joint'], $store->rows['roleType']['rt-any']);

		self::assertSame(expected: '', actual: $this->seat(objectService: $store)->roleTypeOf(caseTypeId: 'ct-joint'));
	}//end testARowOfAnotherGenericRoleIsNeverTaken()

	/**
	 * The service over an ObjectService (the in-memory register unless given; null for none).
	 *
	 * @param object|null|false $objectService The ObjectService, null for none, false for the default store.
	 *
	 * @return CoApplicantSeat
	 */
	private function seat(object|null|false $objectService = false): CoApplicantSeat {
		$service = $objectService;
		if ($objectService === false) {
			$service = $this->store;
		}

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($service);
		$settings->method('getConfigValue')->willReturnCallback(
			static function (string $key, string $default = ''): string {
				$map = ['register' => 'dossiq', 'case_schema' => 'case', 'role_schema' => 'role', 'role_type_schema' => 'roleType'];
				return ($map[$key] ?? $default);
			}
		);

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		foreach (['info', 'warning'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string|\Stringable $message): void {
					$this->logged[] = (string)$message;
				}
			);
		}

		return new CoApplicantSeat(settingsService: $settings, logger: $logger);
	}//end seat()
}//end class
