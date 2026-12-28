<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\CaseTypePartDeleteGuard;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectDeletingEvent;
use OCA\OpenRegister\Event\ObjectLeavingEvent;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * A status type, result type or role type that cases use is not deleted
 * (Ruben's decision of 8 Dec 2026 on dossiq#6410; CT-04e, CT-07d).
 *
 * @spec openspec/specs/case-types/spec.md
 */
#[CoversClass(\OCA\Dossiq\Listener\CaseTypePartDeleteGuard::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LanguageMapText::class)]
class CaseTypePartDeleteGuardTest extends TestCase {

	/**
	 * @var InMemoryRegister The register the guard reads.
	 */
	private InMemoryRegister $store;

	/**
	 * @var bool Whether OpenRegister answers.
	 */
	private bool $reachable = true;

	/**
	 * @var array<int, string> Config keys the guard finds unset.
	 */
	private array $unset = [];

	/**
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = new InMemoryRegister();
		$this->reachable = true;
		// A closed case points at its own result, and the result names the type.
		$this->store->seed(schema: 'case', uuid: 'c-1', row: ['caseType' => 'ct-1', 'status' => 'st-1', 'result' => 'res-1']);
		$this->store->seed(schema: 'result', uuid: 'res-1', row: ['case' => 'c-1', 'resultType' => 'rt-1']);
		$this->store->seed(schema: 'case', uuid: 'c-2', row: ['caseType' => 'ct-1', 'status' => 'st-1']);
		$this->store->seed(schema: 'case', uuid: 'c-3', row: ['caseType' => 'ct-1', 'status' => 'st-2']);
		$this->store->seed(schema: 'role', uuid: 'r-1', row: ['roleType' => 'rot-1', 'name' => 'Technisch adviseur']);
	}//end setUp()

	/**
	 * @param string $schema The schema of the deleted object.
	 * @param string $uuid   Its id.
	 * @param string|array<string, string> $name Its name, or a language map.
	 *
	 * @return ObjectDeletingEvent The event.
	 */
	private function deleteOf(string $schema, string $uuid, string|array $name): ObjectDeletingEvent {
		$entity = new ObjectEntity();
		$entity->setObject(['name' => $name, 'caseType' => 'ct-1']);
		$entity->setSchema($schema);
		$entity->setUuid($uuid);

		return new ObjectDeletingEvent($entity);
	}//end deleteOf()

	/**
	 * @return CaseTypePartDeleteGuard The guard over the in-memory register.
	 */
	private function guard(): CaseTypePartDeleteGuard {
		$config = [
			'register'           => 'dossiq',
			'case_schema'        => 'case',
			'role_schema'        => 'role',
			'result_schema'      => 'result',
			'status_type_schema' => 'statusType',
			'result_type_schema' => 'resultType',
			'role_type_schema'   => 'roleType',
		];
		foreach ($this->unset as $key) {
			unset($config[$key]);
		}

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ($config[$key] ?? $default)
		);
		$settings->method('getObjectService')->willReturnCallback(fn (): ?InMemoryRegister => $this->reachableStore());

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('getLanguageCode')->willReturn('en');
		$l10n->method('t')->willReturnCallback(static fn (string $text, $parameters = []): string => vsprintf($text, (array)$parameters));
		$l10n->method('n')->willReturnCallback(
			static function (string $single, string $plural, int $count, array $parameters = []): string {
				if ($count === 1) {
					return vsprintf($single, $parameters);
				}

				return vsprintf($plural, $parameters);
			}
		);

		return new CaseTypePartDeleteGuard(settingsService: $settings, logger: new NullLogger(), l10n: $l10n);
	}//end guard()

	/**
	 * @return InMemoryRegister|null The register, or null while OpenRegister is away.
	 */
	private function reachableStore(): ?InMemoryRegister {
		if ($this->reachable === true) {
			return $this->store;
		}

		return null;
	}//end reachableStore()

	/**
	 * @return void
	 */
	public function testAStatusThatCasesAreAtIsNotDeleted(): void {
		$event = $this->deleteOf(schema: 'statusType', uuid: 'st-1', name: 'In behandeling');

		$this->guard()->handle($event);

		$this->assertTrue(condition: $event->isPropagationStopped());
		$this->assertSame(expected: 'status-type-in-use', actual: $event->getErrors()['error']);
		$this->assertSame(expected: 2, actual: $event->getErrors()['count']);
		$this->assertSame(
			expected: "Cannot delete status type 'In behandeling': 2 cases are currently at this status",
			actual: $event->getErrors()['message']
		);
	}//end testAStatusThatCasesAreAtIsNotDeleted()

	/**
	 * A translatable status name is stored as a language map; the refusal
	 * names it in the reader's language, not as 'Array'.
	 *
	 * @return void
	 */
	public function testARefusalNamesATranslatedStatusInTheReadersLanguage(): void {
		$event = $this->deleteOf(schema: 'statusType', uuid: 'st-1', name: ['nl' => 'In behandeling', 'en' => 'In progress']);

		$this->guard()->handle($event);

		$this->assertSame(
			expected: "Cannot delete status type 'In progress': 2 cases are currently at this status",
			actual: $event->getErrors()['message']
		);
	}//end testARefusalNamesATranslatedStatusInTheReadersLanguage()

	/**
	 * A language map without the reader's language falls back to Dutch.
	 *
	 * @return void
	 */
	public function testARefusalFallsBackToTheDutchName(): void {
		$event = $this->deleteOf(schema: 'statusType', uuid: 'st-1', name: ['de' => 'In Bearbeitung', 'nl' => 'In behandeling']);

		$this->guard()->handle($event);

		$this->assertSame(
			expected: "Cannot delete status type 'In behandeling': 2 cases are currently at this status",
			actual: $event->getErrors()['message']
		);
	}//end testARefusalFallsBackToTheDutchName()

	/**
	 * @return void
	 */
	public function testAResultThatACaseHasIsNotDeleted(): void {
		$event = $this->deleteOf(schema: 'resultType', uuid: 'rt-1', name: 'Vergunning verleend');

		$this->guard()->handle($event);

		$this->assertTrue(condition: $event->isPropagationStopped());
		$this->assertSame(expected: 'result-type-in-use', actual: $event->getErrors()['error']);
		$this->assertSame(expected: "Cannot delete result type 'Vergunning verleend': referenced by 1 case", actual: $event->getErrors()['message']);
	}//end testAResultThatACaseHasIsNotDeleted()

	/**
	 * The case's own `result` field holds the result's id, never the type's:
	 * a case whose `result` happened to equal a type id is not what is counted.
	 *
	 * @return void
	 */
	public function testAResultIsCountedThroughItsResultsNotTheCaseField(): void {
		$this->store->seed(schema: 'result', uuid: 'res-2', row: ['case' => 'c-2', 'resultType' => 'rt-2']);
		$this->store->seed(schema: 'result', uuid: 'res-3', row: ['case' => 'c-3', 'resultType' => 'rt-2']);
		$this->store->seed(schema: 'case', uuid: 'c-4', row: ['caseType' => 'ct-1', 'result' => 'rt-3']);

		$used = $this->deleteOf(schema: 'resultType', uuid: 'rt-2', name: 'Vergunning geweigerd');
		$this->guard()->handle($used);
		$this->assertSame(expected: "Cannot delete result type 'Vergunning geweigerd': referenced by 2 cases", actual: $used->getErrors()['message']);

		$unused = $this->deleteOf(schema: 'resultType', uuid: 'rt-3', name: 'Ingetrokken');
		$this->guard()->handle($unused);
		$this->assertFalse(condition: $unused->isPropagationStopped());
	}//end testAResultIsCountedThroughItsResultsNotTheCaseField()

	/**
	 * @return void
	 */
	public function testARoleTypeAssignedOnACaseIsNotDeleted(): void {
		$event = $this->deleteOf(schema: 'roleType', uuid: 'rot-1', name: 'Technisch adviseur');

		$this->guard()->handle($event);

		$this->assertTrue(condition: $event->isPropagationStopped());
		$this->assertSame(expected: 'role-type-in-use', actual: $event->getErrors()['error']);
		$this->assertStringContainsString(needle: '1 person', haystack: $event->getErrors()['message']);
	}//end testARoleTypeAssignedOnACaseIsNotDeleted()

	/**
	 * Unused parts go, and so does the cascade of an unused draft case type.
	 *
	 * @return void
	 */
	public function testUnusedPartsAreDeleted(): void {
		foreach ([['statusType', 'st-9'], ['resultType', 'rt-9'], ['roleType', 'rot-9'], ['/api/schemas/statusType', 'st-8']] as [$schema, $uuid]) {
			$event = $this->deleteOf(schema: $schema, uuid: $uuid, name: 'Ongebruikt');
			$this->guard()->handle($event);
			$this->assertFalse(condition: $event->isPropagationStopped(), message: $schema);
		}
	}//end testUnusedPartsAreDeleted()

	/**
	 * A move away is refused like a delete; other schemas pass untouched.
	 *
	 * @return void
	 */
	public function testAMoveIsGuardedAndOtherSchemasPass(): void {
		$move = new ObjectLeavingEvent($this->deleteOf(schema: 'statusType', uuid: 'st-2', name: 'Ontvangen')->getObject());
		$this->guard()->handle($move);
		$this->assertTrue(condition: $move->isPropagationStopped());
		$this->assertSame(expected: 1, actual: $move->getErrors()['count']);

		$other = $this->deleteOf(schema: 'case', uuid: 'st-1', name: 'x');
		$this->guard()->handle($other);
		$this->assertFalse(condition: $other->isPropagationStopped());
	}//end testAMoveIsGuardedAndOtherSchemasPass()

	/**
	 * When the users cannot be read, the delete is refused rather than guessed.
	 *
	 * @return void
	 */
	public function testAnUncheckableDeleteIsRefused(): void {
		$this->reachable = false;
		$event = $this->deleteOf(schema: 'resultType', uuid: 'rt-9', name: 'x');

		$this->guard()->handle($event);

		$this->assertTrue(condition: $event->isPropagationStopped());
		$this->assertSame(expected: 'result-type-unchecked', actual: $event->getErrors()['error']);
	}//end testAnUncheckableDeleteIsRefused()

	/**
	 * A part without an id cannot be checked, so its delete is refused rather than let through.
	 *
	 * @return void
	 */
	public function testAPartWithoutAnIdIsRefusedAsUnchecked(): void {
		$event = $this->deleteOf(schema: 'statusType', uuid: '', name: 'Nieuw');

		$this->guard()->handle($event);

		$this->assertTrue(condition: $event->isPropagationStopped());
		$this->assertSame(expected: 'status-type-unchecked', actual: $event->getErrors()['error']);
	}//end testAPartWithoutAnIdIsRefusedAsUnchecked()

	/**
	 * Without the schema of the objects that use a part, its delete is refused rather than let through.
	 *
	 * @return void
	 */
	public function testWithoutTheUsersSchemaTheDeleteIsRefusedAsUnchecked(): void {
		$this->unset = ['case_schema'];
		$event = $this->deleteOf(schema: 'statusType', uuid: 'st-9', name: 'Nieuw');

		$this->guard()->handle($event);

		$this->assertTrue(condition: $event->isPropagationStopped());
		$this->assertSame(expected: 'status-type-unchecked', actual: $event->getErrors()['error']);
	}//end testWithoutTheUsersSchemaTheDeleteIsRefusedAsUnchecked()

	/**
	 * When the search for users fails, the delete is refused as unchecked.
	 *
	 * @return void
	 */
	public function testAFailingSearchRefusesTheDeleteAsUnchecked(): void {
		$this->store->missingSchemas = ['role'];
		$event = $this->deleteOf(schema: 'roleType', uuid: 'rot-1', name: 'Technisch adviseur');

		$this->guard()->handle($event);

		$this->assertTrue(condition: $event->isPropagationStopped());
		$this->assertSame(expected: 'role-type-unchecked', actual: $event->getErrors()['error']);
	}//end testAFailingSearchRefusesTheDeleteAsUnchecked()

	/**
	 * A part without a name is named by its id in the refusal.
	 *
	 * @return void
	 */
	public function testANamelessPartIsNamedByItsId(): void {
		$event = $this->deleteOf(schema: 'resultType', uuid: 'rt-1', name: '');

		$this->guard()->handle($event);

		$this->assertSame(expected: "Cannot delete result type 'rt-1': referenced by 1 case", actual: $event->getErrors()['message']);
	}//end testANamelessPartIsNamedByItsId()

	/**
	 * At the cap the count is shown with a plus.
	 *
	 * @return void
	 */
	public function testACountAtTheCapIsShownWithAPlus(): void {
		for ($i = 0; $i < CaseTypePartDeleteGuard::COUNT_CAP + 1; $i++) {
			$this->store->seed(schema: 'case', uuid: 'cap-'.$i, row: ['caseType' => 'ct-1', 'status' => 'st-5']);
		}

		$event = $this->deleteOf(schema: 'statusType', uuid: 'st-5', name: 'Druk');

		$this->guard()->handle($event);

		$this->assertSame(expected: CaseTypePartDeleteGuard::COUNT_CAP, actual: $event->getErrors()['count']);
		$this->assertSame(
			expected: "Cannot delete status type 'Druk': 500+ cases are currently at this status",
			actual: $event->getErrors()['message']
		);
	}//end testACountAtTheCapIsShownWithAPlus()

	/**
	 * An object without a schema, and any other event, pass untouched.
	 *
	 * @return void
	 */
	public function testNoSchemaAndOtherEventsPass(): void {
		$event = $this->deleteOf(schema: '', uuid: 'st-1', name: 'x');
		$this->guard()->handle($event);
		$this->assertFalse(condition: $event->isPropagationStopped());

		$other = new class extends \OCP\EventDispatcher\Event {
		};
		$this->guard()->handle($other);
		$this->assertFalse(condition: $other->isPropagationStopped());
	}//end testNoSchemaAndOtherEventsPass()
}//end class
