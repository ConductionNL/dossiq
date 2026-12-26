<?php

/**
 * Tests for the default case type: the guard and the keeper (REQ-CT-13).
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-types/spec.md#req-ct-13-default-case-type-selection
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\CaseTypeDefaultGuard;
use OCA\Dossiq\Listener\CaseTypeDefaultKeeper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A draft cannot be the default; one default at a time, recorded in the app config.
 */
class CaseTypeDefaultTest extends TestCase {

	private const SCHEMA = 'case-type-schema-id';

	/**
	 * The app config the fake settings hold.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * The searches the fake object service received, with the scoping flags it was given.
	 *
	 * @var array<int, array{query: array, rbac: bool, multitenancy: bool}>
	 */
	public array $searches = [];

	/**
	 * The saves the fake object service received.
	 *
	 * @var array<int, array{object: array, uuid: ?string}>
	 */
	private array $saved = [];

	/**
	 * Settings answering the schema, the register and the app config, with an object service.
	 *
	 * @param array<int, array<string, mixed>> $marked The case types the search finds marked.
	 *
	 * @return SettingsServiceInterface
	 */
	private function settings(array $marked = []): SettingsServiceInterface {
		$this->config = array_merge(['case_type_schema' => self::SCHEMA, 'register' => 'dossiq'], $this->config);
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getConfigValue')->willReturnCallback(fn (string $key): string => ($this->config[$key] ?? ''));
		$settings->method('setConfigValue')->willReturnCallback(function (string $key, string $value): void {
			$this->config[$key] = $value;
		});
		$test = $this;
		$objects = new class($marked, $test) {
			/**
			 * @param array<int, array<string, mixed>> $marked The marked case types.
			 * @param CaseTypeDefaultTest              $test   The test collecting saves.
			 */
			public function __construct(private array $marked, private CaseTypeDefaultTest $test) {
			}

			/**
			 * @param array<string, mixed> $query         The query.
			 * @param bool                 $_rbac         Ignored.
			 * @param bool                 $_multitenancy Ignored.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function searchObjects(array $query = [], bool $_rbac = true, bool $_multitenancy = true): array {
				$this->test->searches[] = ['query' => $query, 'rbac' => $_rbac, 'multitenancy' => $_multitenancy];
				return $this->marked;
			}

			/**
			 * @param array<string, mixed> $object        The object.
			 * @param object               $options       The save options.
			 * @param bool                 $_rbac         Ignored.
			 * @param bool                 $_multitenancy Ignored.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, object $options, bool $_rbac = true, bool $_multitenancy = true): array {
				$this->test->recordSave(object: $object, uuid: ($options->uuid ?? null));
				return $object;
			}
		};
		$settings->method('getObjectService')->willReturn($objects);

		return $settings;
	}//end settings()

	/**
	 * Record a save the fake object service received.
	 *
	 * @param array<string, mixed> $object The saved object.
	 * @param string|null          $uuid   The uuid it was saved under.
	 *
	 * @return void
	 */
	public function recordSave(array $object, ?string $uuid): void {
		$this->saved[] = ['object' => $object, 'uuid' => $uuid];
	}//end recordSave()

	/**
	 * The guard.
	 *
	 * @return CaseTypeDefaultGuard
	 */
	private function guard(): CaseTypeDefaultGuard {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new CaseTypeDefaultGuard(
			settingsService: $this->settings(),
			l10n: $l10n,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
	}//end guard()

	/**
	 * The keeper.
	 *
	 * @param array<int, array<string, mixed>> $marked The case types the search finds marked.
	 *
	 * @return CaseTypeDefaultKeeper
	 */
	private function keeper(array $marked = []): CaseTypeDefaultKeeper {
		return new CaseTypeDefaultKeeper(
			settingsService: $this->settings(marked: $marked),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
	}//end keeper()

	/**
	 * A case type entity.
	 *
	 * @param array<string, mixed> $data   The case type fields.
	 * @param string               $uuid   Its id.
	 * @param string               $schema Its schema.
	 *
	 * @return ObjectEntity
	 */
	private function caseType(array $data, string $uuid = 'ct-1', string $schema = self::SCHEMA): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setObject($data);
		$entity->setSchema($schema);
		$entity->setUuid($uuid);

		return $entity;
	}//end caseType()

	/**
	 * A draft marked as the default is refused, on create and on update (CT-13b).
	 *
	 * @return void
	 */
	public function testADraftCannotBeTheDefault(): void {
		$creating = new ObjectCreatingEvent($this->caseType(data: ['isDefault' => true, 'isDraft' => true]));
		$this->guard()->handle($creating);
		$this->assertSame(expected: 'Only published case types can be set as default', actual: $creating->getErrors()['message']);
		$this->assertSame(expected: [CaseTypeDefaultGuard::NOT_PUBLISHED], actual: $creating->getErrors()['codes']);
		$this->assertTrue(condition: $creating->isPropagationStopped(), message: 'the refusal stops the save');

		// The schema defaults isDraft to true: a case type that does not say is a draft.
		$unsaid = new ObjectCreatingEvent($this->caseType(data: ['isDefault' => true]));
		$this->guard()->handle($unsaid);
		$this->assertSame(expected: [CaseTypeDefaultGuard::NOT_PUBLISHED], actual: $unsaid->getErrors()['codes']);

		$entity   = $this->caseType(data: ['isDefault' => true, 'isDraft' => true]);
		$updating = new ObjectUpdatingEvent($entity, $entity);
		$this->guard()->handle($updating);
		$this->assertSame(expected: [CaseTypeDefaultGuard::NOT_PUBLISHED], actual: $updating->getErrors()['codes']);
	}//end testADraftCannotBeTheDefault()

	/**
	 * A published default, an unmarked draft and another schema's object all pass.
	 *
	 * @return void
	 */
	public function testAPublishedDefaultPasses(): void {
		$cases = [
			$this->caseType(data: ['isDefault' => true, 'isDraft' => false]),
			$this->caseType(data: ['isDefault' => false, 'isDraft' => true]),
			$this->caseType(data: ['isDraft' => true]),
			$this->caseType(data: ['isDefault' => true, 'isDraft' => true], schema: 'other-schema'),
		];
		foreach ($cases as $i => $entity) {
			$event = new ObjectCreatingEvent($entity);
			$this->guard()->handle($event);
			$this->assertSame(expected: [], actual: $event->getErrors(), message: (string)$i);
		}
	}//end testAPublishedDefaultPasses()

	/**
	 * Marking a case type records it and unmarks the previous default (CT-13a/13c).
	 *
	 * @return void
	 */
	public function testMarkingRecordsItAndUnmarksTheOther(): void {
		$previous = ['id' => 'ct-old', 'title' => 'Omgevingsvergunning', 'isDefault' => true, 'isDraft' => false, '@self' => ['id' => 'ct-old']];
		$self     = ['id' => 'ct-new', 'title' => 'Subsidieaanvraag', 'isDefault' => true, 'isDraft' => false, '@self' => ['id' => 'ct-new']];
		$this->config = ['default_case_type' => 'ct-old'];

		$entity = $this->caseType(data: ['title' => 'Subsidieaanvraag', 'isDefault' => true, 'isDraft' => false], uuid: 'ct-new');
		$this->keeper(marked: [$previous, $self])->handle(new ObjectUpdatedEvent($entity, $entity));

		$this->assertSame(expected: 'ct-new', actual: $this->config['default_case_type']);
		$this->assertCount(expectedCount: 1, haystack: $this->saved);
		$this->assertSame(expected: 'ct-old', actual: $this->saved[0]['uuid']);
		$this->assertFalse(condition: $this->saved[0]['object']['isDefault']);
		$this->assertArrayNotHasKey(key: '@self', array: $this->saved[0]['object']);
	}//end testMarkingRecordsItAndUnmarksTheOther()

	/**
	 * The previous default is looked up in the case type schema, among the marked, at most fifty, unscoped.
	 *
	 * @return void
	 */
	public function testThePreviousDefaultIsLookedUpUnscopedAmongTheMarked(): void {
		$entity = $this->caseType(data: ['title' => 'Subsidieaanvraag', 'isDefault' => true, 'isDraft' => false], uuid: 'ct-new');

		$this->keeper(marked: [])->handle(new ObjectUpdatedEvent($entity, $entity));

		$this->assertCount(expectedCount: 1, haystack: $this->searches);
		$this->assertSame(
			expected: ['@self' => ['register' => 'dossiq', 'schema' => self::SCHEMA], 'isDefault' => true, '_limit' => 50],
			actual: $this->searches[0]['query']
		);
		$this->assertFalse(condition: $this->searches[0]['rbac']);
		$this->assertFalse(condition: $this->searches[0]['multitenancy']);
	}//end testThePreviousDefaultIsLookedUpUnscopedAmongTheMarked()

	/**
	 * Unmarking the recorded default clears the key; unmarking another leaves it.
	 *
	 * @return void
	 */
	public function testUnmarkingTheDefaultClearsTheKey(): void {
		$this->config = ['default_case_type' => 'ct-1'];
		$other = $this->caseType(data: ['isDefault' => false], uuid: 'ct-2');
		$this->keeper()->handle(new ObjectUpdatedEvent($other, $other));
		$this->assertSame(expected: 'ct-1', actual: $this->config['default_case_type']);

		$self = $this->caseType(data: ['isDefault' => false], uuid: 'ct-1');
		$this->keeper()->handle(new ObjectUpdatedEvent($self, $self));
		$this->assertSame(expected: '', actual: $this->config['default_case_type']);
		$this->assertSame(expected: [], actual: $this->saved);
	}//end testUnmarkingTheDefaultClearsTheKey()

	/**
	 * Another schema's object never touches the key.
	 *
	 * @return void
	 */
	public function testAnotherSchemaIsLeftAlone(): void {
		$entity = $this->caseType(data: ['isDefault' => true], uuid: 'case-1', schema: 'case-schema');
		$this->keeper()->handle(new ObjectCreatedEvent($entity));
		$this->assertArrayNotHasKey(key: 'default_case_type', array: $this->config);
		$this->assertSame(expected: [], actual: $this->saved);
	}//end testAnotherSchemaIsLeftAlone()

	/**
	 * A keeper over a given object service and logger, with the default schema and register.
	 *
	 * @param object|null     $objects The object service, or none.
	 * @param LoggerInterface $logger  The logger.
	 *
	 * @return CaseTypeDefaultKeeper
	 */
	private function keeperOver(?object $objects, LoggerInterface $logger): CaseTypeDefaultKeeper {
		$this->config = array_merge(['case_type_schema' => self::SCHEMA, 'register' => 'dossiq'], $this->config);
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getConfigValue')->willReturnCallback(fn (string $key): string => ($this->config[$key] ?? ''));
		$settings->method('setConfigValue')->willReturnCallback(function (string $key, string $value): void {
			$this->config[$key] = $value;
		});
		$settings->method('getObjectService')->willReturn($objects);

		return new CaseTypeDefaultKeeper(settingsService: $settings, logger: $logger);
	}//end keeperOver()

	/**
	 * An object service whose search answers what it is given, or throws it, and whose save throws.
	 *
	 * @param mixed $answer The search's answer; a Throwable is thrown instead.
	 *
	 * @return object
	 */
	private static function objectsAnswering(mixed $answer): object {
		return new class($answer) {
			/**
			 * @param mixed $answer The search's answer.
			 */
			public function __construct(private mixed $answer) {
			}

			/**
			 * @param array<string, mixed> $query         The query.
			 * @param bool                 $_rbac         Ignored.
			 * @param bool                 $_multitenancy Ignored.
			 *
			 * @return mixed
			 */
			public function searchObjects(array $query = [], bool $_rbac = true, bool $_multitenancy = true): mixed {
				if ($this->answer instanceof \Throwable) {
					throw $this->answer;
				}

				return $this->answer;
			}

			/**
			 * @param array<string, mixed> $object        The object.
			 * @param object               $options       The save options.
			 * @param bool                 $_rbac         Ignored.
			 * @param bool                 $_multitenancy Ignored.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, object $options, bool $_rbac = true, bool $_multitenancy = true): array {
				throw new \RuntimeException('save refused');
			}
		};
	}//end objectsAnswering()

	/**
	 * An event that carries no saved object, or an object without an id, records nothing.
	 *
	 * @return void
	 */
	public function testAnEventWithoutAnObjectOrIdRecordsNothing(): void {
		$this->keeper()->handle(new Event());
		$this->assertArrayNotHasKey(key: 'default_case_type', array: $this->config);

		$entity = $this->caseType(data: ['isDefault' => true], uuid: '');
		$this->keeper()->handle(new ObjectCreatedEvent($entity));
		$this->assertArrayNotHasKey(key: 'default_case_type', array: $this->config);
		$this->assertSame(expected: [], actual: $this->saved);
	}//end testAnEventWithoutAnObjectOrIdRecordsNothing()

	/**
	 * Without a register the new default is recorded but nothing is searched.
	 *
	 * @return void
	 */
	public function testWithoutARegisterOnlyTheKeyIsRecorded(): void {
		$this->config = ['register' => ''];
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		$entity = $this->caseType(data: ['isDefault' => true], uuid: 'ct-new');

		$this->keeperOver(objects: self::objectsAnswering(new \RuntimeException('must not search')), logger: $logger)
			->handle(new ObjectCreatedEvent($entity));

		$this->assertSame(expected: 'ct-new', actual: $this->config['default_case_type']);
	}//end testWithoutARegisterOnlyTheKeyIsRecorded()

	/**
	 * A failed lookup of the previous default is logged; the new default is still recorded.
	 *
	 * @return void
	 */
	public function testAFailedLookupIsLogged(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Dossiq: the previous default case type could not be looked up',
			['exception' => 'search down']
		);
		$entity = $this->caseType(data: ['isDefault' => true], uuid: 'ct-new');

		$this->keeperOver(objects: self::objectsAnswering(new \RuntimeException('search down')), logger: $logger)
			->handle(new ObjectCreatedEvent($entity));

		$this->assertSame(expected: 'ct-new', actual: $this->config['default_case_type']);
	}//end testAFailedLookupIsLogged()

	/**
	 * A search that answers no list unmarks nothing and logs nothing.
	 *
	 * @return void
	 */
	public function testASearchWithoutAListUnmarksNothing(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		$entity = $this->caseType(data: ['isDefault' => true], uuid: 'ct-new');

		$this->keeperOver(objects: self::objectsAnswering(null), logger: $logger)->handle(new ObjectCreatedEvent($entity));

		$this->assertSame(expected: 'ct-new', actual: $this->config['default_case_type']);
	}//end testASearchWithoutAListUnmarksNothing()

	/**
	 * A previous default that cannot be saved unmarked keeps its mark, and that is logged with its id.
	 *
	 * @return void
	 */
	public function testAFailedUnmarkIsLogged(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Dossiq: the previous default case type kept its mark',
			['caseType' => 'ct-old', 'exception' => 'save refused']
		);
		$previous = ['id' => 'ct-old', 'isDefault' => 'true'];
		$entity = $this->caseType(data: ['isDefault' => true], uuid: 'ct-new');

		$this->keeperOver(objects: self::objectsAnswering([$previous]), logger: $logger)->handle(new ObjectCreatedEvent($entity));

		$this->assertSame(expected: 'ct-new', actual: $this->config['default_case_type']);
	}//end testAFailedUnmarkIsLogged()

	/**
	 * A case type that is not marked default is never refused, draft or not.
	 *
	 * @return void
	 */
	public function testANonDefaultCaseTypeIsNeverRefused(): void {
		$guard = $this->guard();

		$this->assertNull(actual: $guard->refusal(caseType: ['isDraft' => true]));
		$this->assertNull(actual: $guard->refusal(caseType: ['isDefault' => false, 'isDraft' => true]));
		$this->assertNull(actual: $guard->refusal(caseType: ['isDefault' => 'yes']));
		$this->assertNotNull(actual: $guard->refusal(caseType: ['isDefault' => '1']));
	}//end testANonDefaultCaseTypeIsNeverRefused()
}//end class
