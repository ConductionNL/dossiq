<?php

/**
 * The attention flag's writes, over a store that refuses what OpenRegister refuses.
 *
 * WHY IT EXISTS. `needsAttention` is readOnly on the case schema, and
 * OpenRegister refuses a changed readOnly value from every caller outside its
 * system context ("Cannot modify readOnly property: needsAttention"). The
 * service patched it together with the flag as the caller, so raising and
 * clearing failed for everybody, administrators included (seen live on
 * NC 34 + OpenRegister main: HTTP 400 attention_write_failed). The flag and its
 * history stay the caller's own write, so the caller's rights still decide;
 * only the stamp is written as the system, and only after that write went
 * through.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * @spec openspec/specs/case-management/spec.md#requirement-an-attention-flag-is-raised-and-cleared-with-a-written-reason-req-mrk-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\CaseAttentionFlagService;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * A case store with OpenRegister's readOnly rule on `needsAttention`.
 */
class AttentionFlagCaseStore {

	/**
	 * Cases by id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public array $cases = [];

	/**
	 * Every accepted patch, in order, with whether it ran as the system.
	 *
	 * @var array<int, array{data: array<string, mixed>, system: bool}>
	 */
	public array $patches = [];

	/**
	 * Whether the caller may change the case at all.
	 *
	 * @var bool
	 */
	public bool $callerMayUpdate = true;

	/**
	 * Whether a runAsSystem() operation is running.
	 *
	 * @var bool
	 */
	private bool $asSystem = false;

	/**
	 * Run an operation as the system, the way OpenRegister's ObjectService does.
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
	 * Read one case.
	 *
	 * @param string                 $id            The id.
	 * @param ObjectFindOptions|null $options       Where to look.
	 * @param bool                   $_rbac         Ignored.
	 * @param bool                   $_multitenancy Ignored.
	 *
	 * @return array<string, mixed>|null
	 */
	public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ?array {
		return ($this->cases[$id] ?? null);
	}//end find()

	/**
	 * Patch one case, refusing what OpenRegister refuses.
	 *
	 * @param ObjectPatch $patch         The patch.
	 * @param bool        $_rbac         Ignored.
	 * @param bool        $_multitenancy Ignored.
	 *
	 * @return array<string, mixed>
	 */
	public function patchObject(ObjectPatch $patch, bool $_rbac = true, bool $_multitenancy = true): array {
		$id = $patch->objectId;
		$data = $patch->data;
		if ($this->asSystem === false && $this->callerMayUpdate === false) {
			throw new RuntimeException('User may not update this case');
		}

		$stored = ($this->cases[$id] ?? []);
		$changesStamp = array_key_exists('needsAttention', $data) === true
			&& ($stored['needsAttention'] ?? null) !== $data['needsAttention'];
		if ($this->asSystem === false && $changesStamp === true) {
			throw new RuntimeException('Cannot modify readOnly property: needsAttention');
		}

		$this->patches[] = ['data' => $data, 'system' => $this->asSystem];
		$this->cases[$id] = array_merge($stored, $data);

		return $this->cases[$id];
	}//end patchObject()
}//end class

/**
 * Raising and clearing the flag write what each writer may write.
 */
final class CaseAttentionFlagWritePathTest extends TestCase {

	private const CASE_ID = '9b1f3c4e-2d6a-4f1e-8a7b-5c3d2e1f0a9b';

	/**
	 * The store the service writes to.
	 *
	 * @var AttentionFlagCaseStore
	 */
	private AttentionFlagCaseStore $store;

	/**
	 * A store holding one unflagged case.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->store = new AttentionFlagCaseStore();
		$this->store->cases[self::CASE_ID] = ['id' => self::CASE_ID, 'title' => 'Dakkapel', 'needsAttention' => false];
	}//end setUp()

	/**
	 * The service over the store.
	 *
	 * @return CaseAttentionFlagService
	 */
	private function service(): CaseAttentionFlagService {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->store);
		$settings->method('getConfigValue')->willReturnMap([
			['register', '', 'dossiq'],
			['case_schema', '', 'case'],
		]);

		return new CaseAttentionFlagService(settingsService: $settings, logger: new NullLogger());
	}//end service()

	/**
	 * Raising writes the flag as the caller, then only the stamp as the system.
	 *
	 * @return void
	 */
	public function testRaisingWritesTheFlagAsTheCallerAndTheStampAsTheSystem(): void {
		$this->service()->raise(caseId: self::CASE_ID, userId: 'hanna', reason: 'Bezwaar dreigt');

		$this->assertCount(expectedCount: 2, haystack: $this->store->patches);

		[$own, $stamp] = $this->store->patches;
		$this->assertFalse(condition: $own['system'], message: 'the flag is the caller\'s own write');
		$this->assertArrayNotHasKey(key: 'needsAttention', array: $own['data']);
		$this->assertSame(expected: 'Bezwaar dreigt', actual: $own['data']['attentionFlag']['reason']);
		$this->assertSame(expected: 'hanna', actual: $own['data']['attentionFlag']['raisedBy']);

		$this->assertTrue(condition: $stamp['system'], message: 'needsAttention is readOnly: only the system may change it');
		$this->assertSame(expected: ['needsAttention' => true], actual: $stamp['data']);
		$this->assertTrue(condition: $this->store->cases[self::CASE_ID]['needsAttention']);
	}//end testRaisingWritesTheFlagAsTheCallerAndTheStampAsTheSystem()

	/**
	 * Clearing does the same the other way round.
	 *
	 * @return void
	 */
	public function testClearingWritesTheStampBackAsTheSystem(): void {
		$service = $this->service();
		$service->raise(caseId: self::CASE_ID, userId: 'hanna', reason: 'Bezwaar dreigt');
		$service->clear(caseId: self::CASE_ID, userId: 'hanna', reason: 'Besproken met de aanvrager');

		$stamp = $this->store->patches[3];
		$this->assertTrue(condition: $stamp['system']);
		$this->assertSame(expected: ['needsAttention' => false], actual: $stamp['data']);
		$this->assertNull(actual: $this->store->cases[self::CASE_ID]['attentionFlag']);
		$this->assertCount(expectedCount: 2, haystack: $this->store->cases[self::CASE_ID]['attentionFlagHistory']);
	}//end testClearingWritesTheStampBackAsTheSystem()

	/**
	 * A caller who may not change the case gets nothing written as the system.
	 *
	 * @return void
	 */
	public function testACallerWhoMayNotChangeTheCaseElevatesNothing(): void {
		$this->store->callerMayUpdate = false;

		try {
			$this->service()->raise(caseId: self::CASE_ID, userId: 'pieter', reason: 'Bezwaar dreigt');
			$this->fail(message: 'a refused write must refuse the act');
		} catch (RuntimeException $e) {
			$this->assertSame(expected: 'attention_write_failed', actual: $e->getMessage());
		}

		$this->assertSame(expected: [], actual: $this->store->patches, message: 'no stamp is written when the caller\'s write was refused');
		$this->assertFalse(condition: $this->store->cases[self::CASE_ID]['needsAttention']);
	}//end testACallerWhoMayNotChangeTheCaseElevatesNothing()

	/**
	 * The state of a flagged case reads back the flag, the history and the counts.
	 *
	 * @return void
	 */
	public function testStateDescribesTheStoredFlag(): void {
		$service = $this->service();
		$service->raise(caseId: self::CASE_ID, userId: 'hanna', reason: 'Bezwaar dreigt');

		$state = $service->state(caseId: self::CASE_ID);

		$this->assertSame(expected: self::CASE_ID, actual: $state['caseId']);
		$this->assertTrue(condition: $state['raised']);
		$this->assertSame(expected: 'hanna', actual: $state['flag']['raisedBy']);
		$this->assertSame(expected: 1, actual: $state['raisings']);
		$this->assertSame(expected: 0, actual: $state['clearings']);
	}//end testStateDescribesTheStoredFlag()

	/**
	 * A flag that is already standing cannot be raised again, and nothing is written.
	 *
	 * @return void
	 */
	public function testRaisingARaisedFlagIsRefused(): void {
		$service = $this->service();
		$service->raise(caseId: self::CASE_ID, userId: 'hanna', reason: 'Bezwaar dreigt');

		try {
			$service->raise(caseId: self::CASE_ID, userId: 'pieter', reason: 'Nogmaals');
			$this->fail(message: 'a second raising must be refused');
		} catch (RuntimeException $e) {
			$this->assertSame(expected: 'already_raised', actual: $e->getMessage());
		}

		$this->assertCount(expectedCount: 2, haystack: $this->store->patches);
	}//end testRaisingARaisedFlagIsRefused()

	/**
	 * A flag that is not standing cannot be cleared, and nothing is written.
	 *
	 * @return void
	 */
	public function testClearingAnUnraisedFlagIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('not_raised');

		try {
			$this->service()->clear(caseId: self::CASE_ID, userId: 'hanna', reason: 'Niets aan de hand');
		} finally {
			$this->assertSame(expected: [], actual: $this->store->patches);
		}
	}//end testClearingAnUnraisedFlagIsRefused()

	/**
	 * A history that is not a list reads as no history, so the flag is down.
	 *
	 * @return void
	 */
	public function testAMalformedHistoryReadsAsNoHistory(): void {
		$case = ['needsAttention' => true, 'attentionFlagHistory' => 'corrupted'];
		$service = $this->service();

		$this->assertSame(expected: [], actual: $service->history(case: $case));
		$this->assertFalse(condition: $service->isRaised(case: $case));
	}//end testAMalformedHistoryReadsAsNoHistory()
}//end class
