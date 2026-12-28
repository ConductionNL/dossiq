<?php

/**
 * CaseTypePortalJointFilingListener unit tests.
 *
 * REQ-PORTAL-033: a case type is not saved with a joint filing when no
 * co-applicant role type would seat the partner. The seat is the REAL class
 * over an in-memory register, so the guard answers what the seat will do.
 * Each refusal is paired with an acceptance: a guard that refuses everything
 * passes every refusal test.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-case-type-declares-a-joint-filing-only-with-a-co-applicant-role-type-req-portal-033
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\CaseTypePortalJointFilingListener;
use OCA\Dossiq\Service\People\CoApplicantSeat;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\Dossiq\Listener\CaseTypePortalJointFilingListener::class)]
#[CoversClass(\OCA\Dossiq\Service\People\CoApplicantSeat::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\PreSaveCheck::class)]
#[UsesClass(\OCA\Dossiq\Listener\CaseTypeSchema::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReferenceId::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\SchemaMembership::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class CaseTypePortalJointFilingListenerTest extends TestCase {

	/**
	 * The joint filing a case type declares.
	 */
	private const FILING = ['label' => 'Samen een vergunning aanvragen'];

	/**
	 * The in-memory register.
	 *
	 * @var InMemoryRegister
	 */
	private InMemoryRegister $store;

	/**
	 * Seed a stakeholder role type on the case type, which seats nobody.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = new InMemoryRegister();
		$this->store->seed(
			schema: 'roleType',
			uuid: 'rt-stakeholder',
			row: ['name' => 'Belanghebbende', 'genericRole' => 'stakeholder', 'caseType' => 'ct-regulier']
		);
	}//end setUp()

	/**
	 * Without a co-applicant role type the update is refused, with the code and the sentence.
	 *
	 * @return void
	 */
	public function testAJointFilingWithoutACoApplicantRoleTypeIsRefused(): void {
		$event = $this->update(payload: ['title' => 'Regulier', 'portalJointFiling' => self::FILING]);

		self::assertTrue(condition: $event->isPropagationStopped());
		self::assertSame(expected: [CaseTypePortalJointFilingListener::ERROR_CODE], actual: $event->getErrors()['codes']);
		self::assertStringContainsString(needle: 'co_initiator', haystack: (string)$event->getErrors()['message']);
	}//end testAJointFilingWithoutACoApplicantRoleTypeIsRefused()

	/**
	 * The case type's own co-applicant role type lets the save through.
	 *
	 * @return void
	 */
	public function testTheCaseTypesOwnCoApplicantRoleTypeLetsItThrough(): void {
		$this->store->seed(
			schema: 'roleType',
			uuid: 'rt-mede',
			row: ['name' => 'Mede-aanvrager', 'genericRole' => 'co_initiator', 'caseType' => 'ct-regulier']
		);

		$event = $this->update(payload: ['title' => 'Regulier', 'portalJointFiling' => self::FILING]);

		self::assertFalse(condition: $event->isPropagationStopped());
	}//end testTheCaseTypesOwnCoApplicantRoleTypeLetsItThrough()

	/**
	 * The instance-wide co-applicant role type seats the partner too, so it lets the save through.
	 *
	 * @return void
	 */
	public function testTheInstanceWideCoApplicantRoleTypeLetsItThrough(): void {
		$this->store->seed(schema: 'roleType', uuid: 'rt-any', row: ['name' => 'Mede-aanvrager', 'genericRole' => 'co_initiator']);

		$event = $this->update(payload: ['title' => 'Regulier', 'portalJointFiling' => self::FILING]);

		self::assertFalse(condition: $event->isPropagationStopped());
	}//end testTheInstanceWideCoApplicantRoleTypeLetsItThrough()

	/**
	 * A co-applicant role type of ANOTHER case type does not count.
	 *
	 * @return void
	 */
	public function testAnotherCaseTypesCoApplicantRoleTypeDoesNotCount(): void {
		$this->store->seed(
			schema: 'roleType',
			uuid: 'rt-other',
			row: ['name' => 'Mede-aanvrager', 'genericRole' => 'co_initiator', 'caseType' => 'ct-other']
		);

		$event = $this->update(payload: ['title' => 'Regulier', 'portalJointFiling' => self::FILING]);

		self::assertTrue(condition: $event->isPropagationStopped());
	}//end testAnotherCaseTypesCoApplicantRoleTypeDoesNotCount()

	/**
	 * A case type that declares no joint filing is not judged.
	 *
	 * @return void
	 */
	public function testACaseTypeWithoutAJointFilingIsNotJudged(): void {
		$event = $this->update(payload: ['title' => 'Regulier']);

		self::assertFalse(condition: $event->isPropagationStopped());
	}//end testACaseTypeWithoutAJointFilingIsNotJudged()

	/**
	 * A new case type is not judged: in an import its role types are stored after it.
	 *
	 * @return void
	 */
	public function testANewCaseTypeIsNotJudged(): void {
		$event = new ObjectCreatingEvent($this->entity(payload: ['title' => 'Regulier', 'portalJointFiling' => self::FILING]));

		$this->listener()->handle($event);

		self::assertFalse(condition: $event->isPropagationStopped());
	}//end testANewCaseTypeIsNotJudged()

	/**
	 * An object of another schema carrying the same key is not judged.
	 *
	 * @return void
	 */
	public function testAnotherSchemaIsNotJudged(): void {
		$event = $this->update(payload: ['portalJointFiling' => self::FILING], schema: 'case-schema-id');

		self::assertFalse(condition: $event->isPropagationStopped());
	}//end testAnotherSchemaIsNotJudged()

	/**
	 * Run the listener on an update of the regulier case type.
	 *
	 * @param array<string, mixed> $payload The saved fields.
	 * @param string               $schema  The schema the object is saved under.
	 *
	 * @return ObjectUpdatingEvent The event, after the listener ran.
	 */
	private function update(array $payload, string $schema = 'case-type-schema-id'): ObjectUpdatingEvent {
		$event = new ObjectUpdatingEvent(
			$this->entity(payload: $payload, schema: $schema),
			$this->entity(payload: ['title' => 'Regulier'], schema: $schema)
		);
		$this->listener()->handle($event);

		return $event;
	}//end update()

	/**
	 * A case type entity as the object API would write it.
	 *
	 * @param array<string, mixed> $payload Its fields.
	 * @param string               $schema  Its schema.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $payload, string $schema = 'case-type-schema-id'): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setObject($payload);
		$entity->setSchema($schema);
		$entity->setUuid('ct-regulier');

		return $entity;
	}//end entity()

	/**
	 * The listener over the in-memory register.
	 *
	 * @return CaseTypePortalJointFilingListener
	 */
	private function listener(): CaseTypePortalJointFilingListener {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => match ($key) {
				'register' => 'dossiq',
				'case_type_schema' => 'case-type-schema-id',
				'role_type_schema' => 'roleType',
				'role_schema' => 'role',
				default => $default,
			}
		);

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);

		return new CaseTypePortalJointFilingListener(
			settingsService: $settings,
			seat: new CoApplicantSeat(settingsService: $settings, logger: $logger),
			logger: $logger,
			l10n: $l10n,
		);
	}//end listener()
}//end class
