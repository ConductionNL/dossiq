<?php

/**
 * The meta line of an end-of-day row: the case number and status of a case,
 * the number and title of the case a task is on, and the time of a note.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Queue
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
 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-each-row-names-its-case
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Queue;

use OCA\Dossiq\Service\Queue\EndOfDayRowMeta;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Task\EngineTaskGateway;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;

/**
 * Tests for {@see EndOfDayRowMeta}.
 */
class EndOfDayRowMetaTest extends TestCase {

	/**
	 * The ids the fake ObjectService was asked to find, in order.
	 *
	 * @var list<string>
	 */
	private array $finds = [];

	/**
	 * The meta reader over register objects by uuid and engine tasks by id.
	 *
	 * @param array<string, array<string, mixed>> $objects Register objects by uuid (cases and status types).
	 * @param array<string, array<string, mixed>> $tasks   Engine tasks by id.
	 *
	 * @return EndOfDayRowMeta The reader.
	 */
	private function meta(array $objects, array $tasks=[]): EndOfDayRowMeta {
		$this->finds = [];
		$objectService = new class($objects, $this->finds) {
			/**
			 * @param array<string, array<string, mixed>> $objects Objects by uuid.
			 * @param list<string>                        $finds   The ids asked for, in order.
			 */
			public function __construct(private array $objects, private array &$finds) {
			}

			/**
			 * @param string $id       The uuid.
			 * @param string $register The register.
			 * @param string $schema   The schema.
			 *
			 * @return object The object.
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): object {
				$this->finds[] = $id;
				$register = $options?->register;
				$schema = $options?->schema;
				if (isset($this->objects[$id]) === false) {
					throw new DoesNotExistException('not found');
				}

				$data = $this->objects[$id];
				return new class($data) {
					/**
					 * @param array<string, mixed> $data The object's data.
					 */
					public function __construct(private array $data) {
					}

					/**
					 * @return array<string, mixed>
					 */
					public function jsonSerialize(): array {
						return $this->data;
					}
				};
			}
		};

		$gateway = $this->createMock(originalClassName: EngineTaskGateway::class);
		$gateway->method('find')->willReturnCallback(
			static fn (string $taskId): ?array => ($tasks[$taskId] ?? null)
		);

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default=''): string => $default
		);

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf($text, array_values($parameters))
		);

		return new EndOfDayRowMeta(settings: $settings, tasks: $gateway, l10n: $l10n, logger: new NullLogger());
	}//end meta()

	/**
	 * A case reads its number and the name of its status; a recorded case
	 * its number and the time of the note.
	 *
	 * @return void
	 */
	public function testACaseNamesItsNumberAndStatus(): void {
		$meta = $this->meta(
			objects: [
				'c1' => ['identifier' => '2026-4836', 'title' => 'Bezwaar parkeerboete Havenstraat', 'status' => 's1'],
				's1' => ['name' => 'In behandeling'],
			]
		);

		$facts = $meta->factsOf(item: ['subjectType' => 'case', 'subjectId' => 'c1']);

		$this->assertSame(expected: '2026-4836 · In behandeling', actual: $meta->openLine(facts: $facts));
		$this->assertSame(expected: '2026-4836 · 15:40', actual: $meta->recordedLine(facts: $facts, time: '15:40'));
	}//end testACaseNamesItsNumberAndStatus()

	/**
	 * A case row whose queue item carries its case reads only the status, and
	 * a status two rows share is read once; a carried case of another id is
	 * not trusted and the row's own case is read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-each-row-names-its-case
	 */
	public function testACarriedCaseAndASharedStatusAreNotReadAgain(): void {
		$meta = $this->meta(
			objects: [
				'c3' => ['identifier' => '2026-0003', 'title' => 'Read from the store', 'status' => 's1'],
				's1' => ['name' => 'In behandeling'],
			]
		);

		$first = $meta->factsOf(item: ['subjectType' => 'case', 'subjectId' => 'c1', 'case' => ['id' => 'c1', 'identifier' => '2026-0001', 'status' => 's1']]);
		$second = $meta->factsOf(item: ['subjectType' => 'case', 'subjectId' => 'c2', 'case' => ['id' => 'c2', 'identifier' => '2026-0002', 'status' => 's1']]);
		$other = $meta->factsOf(item: ['subjectType' => 'case', 'subjectId' => 'c3', 'case' => ['id' => 'c9', 'identifier' => 'wrong']]);

		$this->assertSame(expected: '2026-0001 · In behandeling', actual: $meta->openLine(facts: $first));
		$this->assertSame(expected: '2026-0002 · In behandeling', actual: $meta->openLine(facts: $second));
		$this->assertSame(expected: '2026-0003 · In behandeling', actual: $meta->openLine(facts: $other));
		$this->assertSame(expected: ['s1', 'c3'], actual: $this->finds);
	}//end testACarriedCaseAndASharedStatusAreNotReadAgain()

	/**
	 * A status name stored as a language map reads as its Dutch text, not "Array".
	 *
	 * @spec openspec/changes/archive/2026-11-25-translatable-titles-read-as-text/specs/case-types/spec.md
	 *
	 * @return void
	 */
	public function testAStatusNameStoredAsALanguageMapReadsAsText(): void {
		$meta = $this->meta(
			objects: [
				'c1' => ['identifier' => '2026-4836', 'title' => 'Bezwaar parkeerboete Havenstraat', 'status' => 's1'],
				's1' => ['name' => ['en' => 'In progress', 'nl' => 'In behandeling']],
			]
		);

		$facts = $meta->factsOf(item: ['subjectType' => 'case', 'subjectId' => 'c1']);

		$this->assertSame(expected: '2026-4836 · In behandeling', actual: $meta->openLine(facts: $facts));
	}//end testAStatusNameStoredAsALanguageMapReadsAsText()

	/**
	 * A task names the number and title of the case it is on.
	 *
	 * @return void
	 */
	public function testATaskNamesTheCaseItIsOn(): void {
		$meta = $this->meta(
			objects: ['c9' => ['identifier' => '2026-4839', 'title' => 'Kapvergunning essen Parkweg', 'status' => 's1']],
			tasks: ['t1' => ['id' => 'engine-t1', 'objectUuid' => 'c9']]
		);

		$facts = $meta->factsOf(item: ['subjectType' => 'task', 'subjectId' => 't1']);

		$this->assertSame(expected: 'at 2026-4839 Kapvergunning essen Parkweg', actual: $meta->openLine(facts: $facts));
		$this->assertSame(expected: 'at 2026-4839 · 11:15', actual: $meta->recordedLine(facts: $facts, time: '11:15'));
	}//end testATaskNamesTheCaseItIsOn()

	/**
	 * What cannot be read is left out: a case without a readable status reads
	 * its number, a task on no case reads nothing but the time.
	 *
	 * @return void
	 */
	public function testWhatCannotBeReadIsLeftOut(): void {
		$meta = $this->meta(
			objects: ['c1' => ['identifier' => '2026-4836', 'status' => 'gone']],
			tasks: ['t1' => ['id' => 'engine-t1', 'objectUuid' => '']]
		);

		$case = $meta->factsOf(item: ['subjectType' => 'case', 'subjectId' => 'c1']);
		$task = $meta->factsOf(item: ['subjectType' => 'task', 'subjectId' => 't1']);
		$missing = $meta->factsOf(item: ['subjectType' => 'case', 'subjectId' => 'nope']);

		$this->assertSame(expected: '2026-4836', actual: $meta->openLine(facts: $case));
		$this->assertSame(expected: '', actual: $meta->openLine(facts: $task));
		$this->assertSame(expected: '11:15', actual: $meta->recordedLine(facts: $task, time: '11:15'));
		$this->assertSame(expected: '', actual: $meta->openLine(facts: $missing));
	}//end testWhatCannotBeReadIsLeftOut()

	/**
	 * A task whose engine read throws is left without a case rather than
	 * taking the error up: the row names only the time, and the fault is
	 * logged at debug.
	 *
	 * @return void
	 */
	public function testATaskWhoseEngineReadThrowsNamesNoCase(): void {
		$gateway = $this->createMock(originalClassName: EngineTaskGateway::class);
		$gateway->method('find')->willThrowException(new \RuntimeException('engine down'));

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn(null);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default=''): string => $default
		);

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf($text, array_values($parameters))
		);

		$meta = new EndOfDayRowMeta(settings: $settings, tasks: $gateway, l10n: $l10n, logger: new NullLogger());

		$facts = $meta->factsOf(item: ['subjectType' => 'task', 'subjectId' => 't-broken']);

		$this->assertSame(expected: '', actual: $facts['number']);
		$this->assertSame(expected: '', actual: $meta->openLine(facts: $facts));
	}//end testATaskWhoseEngineReadThrowsNamesNoCase()
}//end class
