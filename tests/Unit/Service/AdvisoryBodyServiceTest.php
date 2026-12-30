<?php

/**
 * AdvisoryBodyService Unit Tests
 *
 * Tests for AdvisoryBodyService covering search ranking, token issuance, and CRUD.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/consultation-management/tasks.md#TASK-CN-03
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\AdvisoryBodyService;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * ObjectService stub for advisory body tests.
 */
interface AdvisoryObjectServiceStub {

	/**
	 * Search objects by register/schema slug.
	 *
	 * @param string $register The register slug.
	 * @param string $schema The schema slug.
	 * @param array $filters The query filters.
	 *
	 * @return array
	 */
	public function searchObjectsBySlug(string $register, string $schema, array $filters): array;

	/**
	 * Search objects by numeric @self query.
	 *
	 * @param array $query The query payload.
	 *
	 * @return array
	 */
	public function searchObjects(array $query): array;

	/**
	 * Find a single object by id.
	 *
	 * @param string $id The object id.
	 * @param string $register The register slug.
	 * @param string $schema The schema slug.
	 *
	 * @return array
	 */
	public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): array;

	/**
	 * Save or update an object.
	 *
	 * @param string $register The register slug.
	 * @param string $schema The schema slug.
	 * @param array $data The object payload.
	 * @param string $id Optional id for update.
	 *
	 * @return object
	 */
	public function saveObject(string $register, string $schema, array $data, string $id = ''): object;

	/**
	 * Delete an object by id.
	 *
	 * @param string $register The register slug.
	 * @param string $schema The schema slug.
	 * @param string $id The object id.
	 *
	 * @return void
	 */
	// OpenRegister's real signature is deleteObject(uuid, register, schema). This
	// fake declared (register, schema, id), so it accepted the transposed
	// positional call the service was making and no test could ever see the bug.
	// A fake that agrees with the caller instead of with the callee cannot fail.
	public function deleteObject(ObjectDeletion $deletion, bool $_rbac = true, bool $_multitenancy = true, bool $_retentionSweep = false): void;
}//end interface

/**
 * Unit tests for AdvisoryBodyService.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\AdvisoryBodyService::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ConfiguredSchemaRows::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class AdvisoryBodyServiceTest extends TestCase {

	/**
	 * Mocked SettingsService.
	 *
	 * @var SettingsService|MockObject
	 */
	private SettingsService $settings;

	/**
	 * Mocked LoggerInterface.
	 *
	 * @var LoggerInterface|MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Service under test.
	 *
	 * @var AdvisoryBodyService
	 */
	private AdvisoryBodyService $service;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->settings = $this->createMock(SettingsService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->service = new AdvisoryBodyService(
			settingsService: $this->settings,
			logger: $this->logger,
		);

	}//end setUp()

	/**
	 * searchBySpecialization returns bodies with matching tags first.
	 *
	 * @return void
	 */
	public function testSearchBySpecializationRanksMatchingFirst(): void {
		$objectService = $this->createMock(AdvisoryObjectServiceStub::class);

		$bodies = [
			['id' => 'b1', 'name' => 'Welstandscommissie', 'active' => true, 'specializations' => ['welstand', 'esthetiek']],
			['id' => 'b2', 'name' => 'Brandweer',          'active' => true, 'specializations' => ['brandveiligheid']],
			['id' => 'b3', 'name' => 'Milieudienst',       'active' => true, 'specializations' => ['milieu', 'brandveiligheid']],
		];

		$objectService->method('searchObjectsBySlug')->willReturn($bodies);
		$this->settings->method('getObjectService')->willReturn($objectService);
		$this->settings->method('getConfigValue')->willReturn('some-id');

		$results = $this->service->searchBySpecialization(query: 'brand');

		// b2 and b3 match 'brand' in their specializations — should appear before b1.
		$this->assertCount(3, $results);
		$ids = array_column($results, 'id');
		$this->assertContains('b2', array_slice($ids, 0, 2));
		$this->assertContains('b3', array_slice($ids, 0, 2));
		$this->assertSame('b1', $ids[2]);

	}//end testSearchBySpecializationRanksMatchingFirst()

	// testIssueSecureTokenReturns64CharHexString was removed with
	// AdvisoryBodyService::issueSecureToken(). Nothing minted a consultation
	// access token, so the surface it fed could never be entered, and adding
	// a minter with no route and no guard in front of it was not the remedy.
	// case-sharing-mints-access-links deleted that surface and replaced it:
	// an advisory body now receives an OpenRegister access link declaring
	// `comment`, minted by a route and guarded. See
	// ExternalConsultationLinkServiceTest.

	/**
	 * findAll returns empty array when ObjectService is unavailable.
	 *
	 * @return void
	 */
	public function testFindAllReturnsEmptyArrayWhenObjectServiceUnavailable(): void {
		$this->settings->method('getObjectService')->willReturn(null);

		$result = $this->service->findAll();
		$this->assertSame([], $result);

	}//end testFindAllReturnsEmptyArrayWhenObjectServiceUnavailable()

	/**
	 * save throws RuntimeException when ObjectService is unavailable.
	 *
	 * @return void
	 */
	public function testSaveThrowsWhenObjectServiceUnavailable(): void {
		$this->settings->method('getObjectService')->willReturn(null);

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('OpenRegister is not available');

		$this->service->save(data: ['name' => 'Test'], id: '');

	}//end testSaveThrowsWhenObjectServiceUnavailable()

	/**
	 * Delete passes the UUID as the uuid, not as the register.
	 *
	 * This is the assertion the suite was missing. The service called
	 * `deleteObject($register, $schema, $id)` positionally against a signature
	 * of `(uuid, register, schema)`, so all three arguments were transposed and
	 * every delete looked up a register whose id was really a schema's. It
	 * 500'd on a live instance every time, and the fake above accepted it
	 * because the fake had been written to match the caller rather than
	 * OpenRegister.
	 *
	 * The same defect shipped in four other services. ChecklistTemplateStore (then InspectionChecklistService)
	 * carries a docblock describing it, found the same way and never swept.
	 *
	 * @return void
	 */
	public function testDeletePassesTheUuidAsTheUuid(): void {
		$received = [];

		$objectService = $this->createMock(AdvisoryObjectServiceStub::class);
		$objectService->method('deleteObject')->willReturnCallback(
			function (ObjectDeletion $deletion) use (&$received): void {
				$uuid = $deletion->uuid;
				$register = $deletion->target->register;
				$schema = $deletion->target->schema;
				$received = ['uuid' => $uuid, 'register' => $register, 'schema' => $schema];
			}
		);

		$this->settings->method('getObjectService')->willReturn($objectService);
		$this->settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ['register' => 'reg-1', 'advisory_body_schema' => 'schema-9'][$key] ?? ''
		);

		$this->service->delete('body-uuid-1');

		$this->assertSame(
			['uuid' => 'body-uuid-1', 'register' => 'reg-1', 'schema' => 'schema-9'],
			$received,
			'a transposed positional call would put the register in the uuid slot'
		);

	}//end testDeletePassesTheUuidAsTheUuid()

	/**
	 * An object service that records each save and answers what it is given (advice-onto-task 1.1 pin).
	 *
	 * @param mixed $answer What saveObject answers.
	 *
	 * @return object
	 */
	private function savingStore(mixed $answer): object {
		$store = new class ($answer) {
			/** @var array<int, array<int, mixed>> */
			public array $saves = [];

			/**
			 * Holds the answer every save returns.
			 *
			 * @param mixed $answer The answer.
			 */
			public function __construct(private mixed $answer) {
			}

			/**
			 * Records the save and returns the answer.
			 *
			 * @param mixed ...$args The save arguments.
			 *
			 * @return mixed
			 */
			public function saveObject(mixed ...$args): mixed {
				$this->saves[] = $args;
				return $this->answer;
			}
		};
		$this->settings->method('getObjectService')->willReturn($store);
		$this->settings->method('getConfigValue')->willReturn('some-id');

		return $store;
	}//end savingStore()

	/**
	 * A create saves without an id and answers the stored array; an update passes its id.
	 *
	 * @return void
	 */
	public function testACreateSavesWithoutAnIdAndAnUpdateWithIt(): void {
		$store = $this->savingStore(answer: ['id' => 'b-new', 'name' => 'Welstand']);

		$this->assertSame(expected: ['id' => 'b-new', 'name' => 'Welstand'], actual: $this->service->save(data: ['name' => 'Welstand']));
		$this->service->save(data: ['name' => 'Welstand'], id: 'b-1');

		$this->assertCount(expectedCount: 3, haystack: $store->saves[0]);
		$this->assertSame(expected: 'b-1', actual: $store->saves[1][3] ?? null);
	}//end testACreateSavesWithoutAnIdAndAnUpdateWithIt()

	/**
	 * A save that answers neither an array nor an object answers the id it was saved under.
	 *
	 * @return void
	 */
	public function testAnUnreadableAnswerKeepsTheIdItWasSavedUnder(): void {
		$this->savingStore(answer: null);

		$this->assertSame(expected: ['id' => 'b-1'], actual: $this->service->save(data: ['name' => 'Welstand'], id: 'b-1'));
	}//end testAnUnreadableAnswerKeepsTheIdItWasSavedUnder()
}//end class
