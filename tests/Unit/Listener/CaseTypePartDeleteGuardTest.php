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
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * A status type, result type or role type that cases use is not deleted
 * (Ruben's decision of 8 Dec 2026 on dossiq#6410; CT-04e, CT-07d).
 *
 * @covers \OCA\Dossiq\Listener\CaseTypePartDeleteGuard
 * @uses \OCA\Dossiq\Service\Support\ObjectSearch
 *
 * @spec openspec/specs/case-types/spec.md
 */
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
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = new InMemoryRegister();
		$this->reachable = true;
		$this->store->seed(schema: 'case', uuid: 'c-1', row: ['caseType' => 'ct-1', 'status' => 'st-1', 'result' => 'rt-1']);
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
			'status_type_schema' => 'statusType',
			'result_type_schema' => 'resultType',
			'role_type_schema'   => 'roleType',
		];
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
}//end class
