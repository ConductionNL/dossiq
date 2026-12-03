<?php

/**
 * Tests for RelatedCaseStarter.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/complaints-are-a-case-type/specs/complaint-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Kernel\Contracts\CaseRelationServiceInterface;
use OCA\Dossiq\Service\RelatedCaseStarter;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A related case takes the chosen type and the source's description, and is linked back as a follow-up.
 */
class RelatedCaseStarterTest extends TestCase {

	/**
	 * Every write, by schema.
	 *
	 * @var array<int, array{schema: string, object: array<string, mixed>}>
	 */
	private array $writes = [];

	private CaseRelationServiceInterface&MockObject $relations;

	/**
	 * Set up the relation service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->writes = [];
		$this->relations = $this->createMock(CaseRelationServiceInterface::class);
	}//end setUp()

	/**
	 * The starter over an in-memory store.
	 *
	 * @param array<string, array<string, mixed>> $store Objects by id.
	 *
	 * @return RelatedCaseStarter The service under test.
	 */
	private function starter(array $store): RelatedCaseStarter {
		$writes = &$this->writes;
		$objects = new class($store, $writes) {
			/**
			 * Constructor.
			 *
			 * @param array<string, array<string, mixed>>                              $store  Objects by id.
			 * @param array<int, array{schema: string, object: array<string, mixed>}> $writes The write log.
			 */
			public function __construct(private array $store, private array &$writes) {
			}//end __construct()

			/**
			 * OpenRegister's find(): null for an unknown id.
			 *
			 * @param string                 $id      The id.
			 * @param ObjectFindOptions|null $options The register and schema.
			 *
			 * @return array<string, mixed>|null The object.
			 */
			public function find(string $id, ?ObjectFindOptions $options = null): ?array {
				return ($this->store[$id] ?? null);
			}//end find()

			/**
			 * OpenRegister's saveObject(): records the write and mints an id.
			 *
			 * @param array<string, mixed> $object  The object.
			 * @param ObjectSaveOptions    $options The target.
			 *
			 * @return array<string, mixed> The written object.
			 */
			public function saveObject(array $object, ObjectSaveOptions $options): array {
				$object['id'] = 'new-' . (count($this->writes) + 1);
				$this->writes[] = ['schema' => (string)$options->target->schema, 'object' => $object];

				return $object;
			}//end saveObject()
		};

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ([
				'register' => 'dossiq',
				'case_schema' => 'case',
				'case_type_schema' => 'caseType',
			][$key] ?? $default)
		);

		return new RelatedCaseStarter($settings, $this->relations, $this->createMock(LoggerInterface::class));
	}//end starter()

	/**
	 * The complaint and the investigation type.
	 *
	 * @return array<string, array<string, mixed>> The store.
	 */
	private function store(): array {
		return [
			'case-1' => [
				'id' => 'case-1',
				'title' => 'Klacht over de afhandeling van een melding',
				'description' => 'R. de Boer klaagt over een losse stoeptegel.',
				'caseType' => 'type-klacht',
				'requester' => 'person-1',
				'properties' => [['name' => 'klager', 'value' => 'R. de Boer']],
				'status' => 'status-hoorgesprek',
			],
			'type-onderzoek' => ['id' => 'type-onderzoek', 'initialStatus' => 'status-start'],
		];
	}//end store()

	/**
	 * The new case takes the chosen type at its initial status and the source's description, nothing else.
	 *
	 * @return void
	 */
	public function testTheNewCaseIsOfTheChosenTypeAndCarriesOnlyTheDescription(): void {
		$this->relations->method('addRelation')->willReturn(['ok' => true]);

		$created = $this->starter($this->store())->start('case-1', 'type-onderzoek', 'Intern onderzoek');

		$this->assertSame('new-1', $created['id']);
		$this->assertCount(1, $this->writes);
		$written = $this->writes[0]['object'];
		$this->assertSame('case', $this->writes[0]['schema']);
		$this->assertSame('type-onderzoek', $written['caseType']);
		$this->assertSame('Intern onderzoek', $written['title']);
		$this->assertSame('status-start', $written['status']);
		$this->assertSame('R. de Boer klaagt over een losse stoeptegel.', $written['description']);
		$this->assertArrayNotHasKey('requester', $written);
		$this->assertArrayNotHasKey('properties', $written);
	}//end testTheNewCaseIsOfTheChosenTypeAndCarriesOnlyTheDescription()

	/**
	 * The new case is linked back to the source as its follow-up.
	 *
	 * @return void
	 */
	public function testTheNewCaseIsLinkedAsAFollowUp(): void {
		$this->relations->expects($this->once())->method('addRelation')
			->with('new-1', 'case-1', 'vervolg')
			->willReturn(['ok' => true]);

		$created = $this->starter($this->store())->start('case-1', 'type-onderzoek');

		$this->assertTrue($created['linked']);
		$this->assertSame('Klacht over de afhandeling van een melding', $this->writes[0]['object']['title']);
	}//end testTheNewCaseIsLinkedAsAFollowUp()

	/**
	 * A refused link leaves the new case standing and says so.
	 *
	 * @return void
	 */
	public function testARefusedLinkLeavesTheCaseStanding(): void {
		$this->relations->method('addRelation')->willReturn(['ok' => false, 'reason' => 'duplicate']);

		$created = $this->starter($this->store())->start('case-1', 'type-onderzoek');

		$this->assertFalse($created['linked']);
		$this->assertCount(1, $this->writes);
	}//end testARefusedLinkLeavesTheCaseStanding()

	/**
	 * A missing or unknown case type, or an unknown source, writes nothing.
	 *
	 * @return void
	 */
	public function testRefusalsWriteNothing(): void {
		$this->relations->expects($this->never())->method('addRelation');
		$cases = [
			['case-1', '', 'case_type_required'],
			['case-1', 'type-gone', 'case_type_not_found'],
			['case-gone', 'type-onderzoek', 'case_not_found'],
		];

		foreach ($cases as [$caseId, $type, $code]) {
			try {
				$this->starter($this->store())->start($caseId, $type);
				$this->fail('expected ' . $code);
			} catch (RuntimeException $e) {
				$this->assertSame($code, $e->getMessage());
			}
		}

		$this->assertSame([], $this->writes);
	}//end testRefusalsWriteNothing()
}//end class
