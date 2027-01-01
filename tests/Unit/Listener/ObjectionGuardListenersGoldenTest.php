<?php

/**
 * Golden test for the decision guard listener.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\ObjectionDecisionListener;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\MatchesGoldenFiles;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\Dossiq\Tests\Support\LegacyObjectArgs;

/**
 * Every config read, store call and log line of the two listeners, per world.
 *
 * @spec openspec/specs/bezwaar-decision/spec.md
 */
#[CoversClass(\OCA\Dossiq\Listener\ObjectionDecisionListener::class)]
#[CoversTrait(\OCA\Dossiq\Listener\Support\ObjectUpdatePayload::class)]
#[CoversTrait(\OCA\Dossiq\Listener\Support\ReadsEventObjects::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Command\Backfill\OpenRegisterRowNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Listener\ObjectionObject::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\SerialisedObject::class)]
class ObjectionGuardListenersGoldenTest extends TestCase {
	use MatchesGoldenFiles;

	/**
	 * The calls, in order.
	 *
	 * @var list<array<string, mixed>>
	 */
	public array $log = [];

	/**
	 * The worlds: listener, event kind, new payload, old payload, whether a store is there.
	 *
	 * @return array<string, array{0: string, 1: string, 2: array<string, mixed>, 3: array<string, mixed>|null, 4: bool}>
	 */
	public static function worlds(): array {
		$decided = ['id' => 'b-1', 'status' => 'Decision on objection', '@self' => ['id' => 'b-1', 'schema' => 'objection']];

		return [
			'decision guard reverts' => ['decision', 'updated', $decided, ['status' => 'Hearing held'], true],
			'decision guard without an old status' => ['decision', 'updated', $decided, null, true],
			'decision guard without a store' => ['decision', 'updated', $decided, ['status' => 'Hearing held'], false],
			'decision guard on another status' => ['decision', 'updated', array_replace($decided, ['status' => 'Received']), null, true],
			'decision guard on another schema' => ['decision', 'updated', array_replace($decided, ['@self' => ['schema' => 'case']]), null, true],
			'decision guard on a created object' => ['decision', 'created', $decided, null, true],
			'decision guard on a plain event' => ['decision', 'plain', $decided, null, true],
			'decision guard, schema slug under self' => [
				'decision',
				'updated',
				array_replace($decided, ['@self' => ['schemaSlug' => 'objection']]),
				['status' => 'Hearing held'],
				true,
			],
			'decision guard, schema slug at the top' => [
				'decision',
				'updated',
				array_replace($decided, ['@self' => [], '_schemaSlug' => 'objection']),
				['status' => 'Hearing held'],
				true,
			],
		];
	}//end worlds()

	/**
	 * The calls match the recording.
	 *
	 * @param string                    $listener `decision`.
	 * @param string                    $kind     `updated`, `created` or `plain`.
	 * @param array<string, mixed>      $new      The new payload.
	 * @param array<string, mixed>|null $old      The old payload.
	 * @param bool                      $store    Whether a store is there.
	 *
	 * @return void
	 */
	#[DataProvider('worlds')]
	public function testTheListenerMatchesTheRecording(string $listener, string $kind, array $new, ?array $old, bool $store): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(
			function (string $key): string {
				$this->log[] = ['getConfigValue' => $key];
				return ['register' => 'reg', 'bezwaar_schema' => 'objection', 'appeal_schema' => 'appeal', 'objection_decision_schema' => 'decision'][$key] ?? $key;
			}
		);
		$objects = null;
		if ($store === true) {
			$objects = $this->store();
		}

		$settings->method('getObjectService')->willReturn($objects);

		$logger = $this->createMock(LoggerInterface::class);
		foreach (['debug', 'warning', 'error', 'info'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string $message, array $context = []) use ($level): void {
					$this->log[] = [$level => $message, 'context' => $context];
				}
			);
		}

		$instance = new ObjectionDecisionListener(settingsService: $settings, logger: $logger);

		$instance->handle($this->event(kind: $kind, new: $new, old: $old));

		$name = trim(strtolower((string)preg_replace('/[^a-z]+/i', '-', $this->dataName())), '-');
		$this->assertMatchesGolden(name: 'objection-guard-listeners/' . $name, value: $this->log);
	}//end testTheListenerMatchesTheRecording()

	/**
	 * The event.
	 *
	 * @param string                    $kind `updated`, `created` or `plain`.
	 * @param array<string, mixed>      $new  The new payload.
	 * @param array<string, mixed>|null $old  The old payload.
	 *
	 * @return Event
	 */
	private function event(string $kind, array $new, ?array $old): Event {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($new);
		if ($kind === 'plain') {
			return new Event();
		}

		if ($kind === 'created') {
			return new ObjectCreatedEvent($entity);
		}

		$oldEntity = null;
		if ($old !== null) {
			$oldEntity = $this->createMock(ObjectEntity::class);
			$oldEntity->method('jsonSerialize')->willReturn($old);
		}

		return new ObjectUpdatedEvent($entity, $oldEntity);
	}//end event()

	/**
	 * A store that records every call: no decision is decided, the source objection is open.
	 *
	 * @return object
	 */
	private function store(): object {
		return new class ($this) {
			/**
			 * Constructor.
			 *
			 * @param ObjectionGuardListenersGoldenTest $test The test keeping the log.
			 */
			public function __construct(private readonly ObjectionGuardListenersGoldenTest $test) {
			}

			/**
			 * List objects.
			 *
			 * @param array<string, mixed> $config The query.
			 *
			 * @return array<int, mixed>
			 */
			public function findAll(array $config = []): array {
				$this->test->log[] = ['findAll' => $config];
				return [['id' => 'd-1', 'status' => 'draft']];
			}

			/**
			 * Find one object.
			 *
			 * @param mixed ...$args The arguments.
			 *
			 * @return array<string, mixed>
			 */
			public function find(mixed ...$args): array {
				$args = LegacyObjectArgs::flatten(args: $args);
				$this->test->log[] = ['find' => $args];
				return ['id' => 'b-1', 'status' => 'Handled', 'dwingendStatus' => false];
			}

			/**
			 * Patch one object.
			 *
			 * @param mixed ...$args The arguments.
			 *
			 * @return array<string, mixed>
			 */
			public function patchObject(mixed ...$args): array {
				$args = LegacyObjectArgs::flatten(args: $args);
				$this->test->log[] = ['patchObject' => $args];
				return ['id' => 'b-1'];
			}
		};
	}//end store()
}//end class
