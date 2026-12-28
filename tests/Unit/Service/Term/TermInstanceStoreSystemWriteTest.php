<?php

/**
 * A term written with nobody signed in is written as the system.
 *
 * Rehearsal R3: the example set install created its cases from occ, with no
 * user, and every one of them logged "TermInstanceStore persist failed:
 * User 'Anonymous' does not have permission to 'create' objects in schema
 * 'Term instance'", so those cases had no term.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Service\Term
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/specs/termijn-binding/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Term\TermInstanceStore;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Saves a term through an object service that refuses an anonymous create.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Term\TermInstanceStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
class TermInstanceStoreSystemWriteTest extends TestCase {

	/**
	 * An object service that refuses a write outside the system context, as
	 * OpenRegister refuses "Anonymous", and counts the system runs.
	 *
	 * @return object
	 */
	private function objectService(): object {
		return new class {
			/**
			 * Whether an operation runs as the system right now.
			 *
			 * @var bool
			 */
			public bool $inSystem = false;

			/**
			 * How many operations ran as the system.
			 *
			 * @var int
			 */
			public int $systemRuns = 0;

			/**
			 * The RBAC flag of every save.
			 *
			 * @var list<bool>
			 */
			public array $rbac = [];

			/**
			 * Run an operation as the system.
			 *
			 * @param callable $operation The operation.
			 *
			 * @return mixed
			 */
			public function runAsSystem(callable $operation): mixed {
				$this->systemRuns++;
				$this->inSystem = true;
				try {
					return $operation();
				} finally {
					$this->inSystem = false;
				}
			}

			/**
			 * Save an object; refused outside the system context.
			 *
			 * @param array<string, mixed> $object   The object.
			 * @param mixed                $register The register.
			 * @param mixed                $schema   The schema.
			 * @param string|null          $uuid     The uuid.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				$this->rbac[] = $_rbac;
				if ($this->inSystem === false) {
					throw new RuntimeException("User 'Anonymous' does not have permission to 'create' objects in schema 'Term instance'");
				}

				return $object + ['id' => 'term-1'];
			}
		};
	}//end objectService()

	/**
	 * The store over that service, with this user signed in.
	 *
	 * @param object     $objectService The object service.
	 * @param IUser|null $user          The signed-in user, or null.
	 *
	 * @return TermInstanceStore
	 */
	private function store(object $objectService, ?IUser $user): TermInstanceStore {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(
			fn (string $key): string => ['register' => 'dossiq', 'termijn_instance_schema' => 'termInstance'][$key] ?? ''
		);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new TermInstanceStore(settingsService: $settings, logger: new NullLogger(), userSession: $session);
	}//end store()

	/**
	 * With nobody signed in, the term is saved as the system.
	 *
	 * @return void
	 */
	public function testATermWrittenByNobodyIsWrittenAsTheSystem(): void {
		$objectService = $this->objectService();

		$saved = $this->store(objectService: $objectService, user: null)->save(schemaConfigKey: 'termijn_instance_schema', object: ['case' => 'case-1']);

		self::assertSame('term-1', $saved['id'] ?? null);
		self::assertSame(1, $objectService->systemRuns);
		// Without RBAC as well: inside OpenRegister's anonymous evaluation scope,
		// where a portal filing is saved, runAsSystem() alone does not elevate.
		self::assertSame([false], $objectService->rbac);
	}//end testATermWrittenByNobodyIsWrittenAsTheSystem()

	/**
	 * Control: a signed-in user's write is never elevated.
	 *
	 * @return void
	 */
	public function testASignedInUsersTermIsWrittenAsThatUser(): void {
		$objectService = $this->objectService();

		$saved = $this->store(objectService: $objectService, user: $this->createMock(IUser::class))->save(schemaConfigKey: 'termijn_instance_schema', object: ['case' => 'case-1']);

		self::assertNull($saved);
		self::assertSame(0, $objectService->systemRuns);
		self::assertSame([true], $objectService->rbac);
	}//end testASignedInUsersTermIsWrittenAsThatUser()

	/**
	 * A term event names the signed-in user in place of 'system'; a named role stays,
	 * and with nobody signed in (or no session at all) it stays 'system'.
	 *
	 * @return void
	 */
	public function testAnEventIsRecordedForTheSignedInUser(): void {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('anna');
		$signedIn = $this->createMock(originalClassName: IUserSession::class);
		$signedIn->method('getUser')->willReturn($user);
		$nobody = $this->createMock(originalClassName: IUserSession::class);
		$nobody->method('getUser')->willReturn(null);

		$store = new TermInstanceStore(settingsService: $settings, logger: new NullLogger(), userSession: $signedIn);
		self::assertSame(expected: 'anna', actual: $store->actorFor(actor: 'system'));
		self::assertSame(expected: 'supervisor', actual: $store->actorFor(actor: 'supervisor'));

		$store = new TermInstanceStore(settingsService: $settings, logger: new NullLogger(), userSession: $nobody);
		self::assertSame(expected: 'system', actual: $store->actorFor(actor: 'system'));

		$store = new TermInstanceStore(settingsService: $settings, logger: new NullLogger());
		self::assertSame(expected: 'system', actual: $store->actorFor(actor: 'system'));
	}//end testAnEventIsRecordedForTheSignedInUser()
}//end class
