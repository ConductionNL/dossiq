<?php

/**
 * CaseDeadlineMirror settled-memo unit tests.
 *
 * One save of a term instance is followed twice (the after-save listener and
 * TermService right after the save). The second follow of the same instance
 * is skipped while nothing saved the case or moved a term in between, and is
 * never skipped once something did.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/termijn-binding/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Term\CaseDeadlineMirror;
use OCA\Dossiq\Service\Term\TermInstanceStore;
use OCA\Dossiq\Tests\Unit\Service\FakeTermijnStore;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Term\CaseDeadlineMirror::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermInstanceStore::class)]
#[UsesClass(\OCA\Dossiq\Service\TermKind::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\MirroredCaseDeadline::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\StatutoryTermReading::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\SettledTermMarks::class)]
class CaseDeadlineMirrorSettledTest extends TestCase {

	/**
	 * The store.
	 *
	 * @var FakeTermijnStore
	 */
	private FakeTermijnStore $objects;

	/**
	 * The mirror under test.
	 *
	 * @var CaseDeadlineMirror
	 */
	private CaseDeadlineMirror $mirror;

	/**
	 * The term instance the tests follow.
	 *
	 * @var array<string, mixed>
	 */
	private array $term = [
		'id' => 't1',
		'case' => 'case-1',
		'kind' => 'statutory',
		'status' => 'lopend',
		'startDate' => '2026-09-01T09:00:00+02:00',
		'endDateCurrent' => '2026-11-12',
	];

	/**
	 * Wire the mirror over a store holding one case and its statutory term.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = new FakeTermijnStore();
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'register' => 'dossiq',
				'case_schema' => 'case',
				'termijn_instance_schema' => 'deadlineInstance',
				default => '',
			}
		);

		$logger = $this->createMock(LoggerInterface::class);
		$this->mirror = new CaseDeadlineMirror(
			settingsService: $settings,
			store: new TermInstanceStore(settingsService: $settings, logger: $logger),
			logger: $logger,
		);

		$this->objects->seed('case', ['id' => 'case-1', 'deadline' => '2026-11-02']);
		$this->objects->seed('deadlineInstance', $this->term);
	}//end setUp()

	/**
	 * Make the stored case disagree behind the mirror's back, without a save that asks deadlineFor().
	 *
	 * @return void
	 */
	private function staleCase(): void {
		$this->objects->seed('case', ['id' => 'case-1', 'deadline' => '2026-01-01']);
	}//end staleCase()

	/**
	 * The second follow of the same saved instance reads nothing and writes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	public function testTheSameInstanceIsFollowedOnce(): void {
		self::assertTrue($this->mirror->followInstance($this->term), 'The first follow writes the case.');

		$this->staleCase();
		self::assertFalse($this->mirror->followInstance($this->term), 'The second follow of the same instance is skipped.');
		self::assertSame('2026-01-01', $this->objects->get('case', 'case-1')['deadline'], 'Skipped means not read and not written.');
	}//end testTheSameInstanceIsFollowedOnce()

	/**
	 * A follow that found the case already in line settles it too.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	public function testAnAgreeingCaseIsSettledToo(): void {
		$this->objects->seed('case', ['id' => 'case-1', 'deadline' => '2026-11-12', CaseDeadlineMirror::FIELD => '2026-11-12']);
		self::assertFalse($this->mirror->followInstance($this->term));

		$this->staleCase();
		self::assertFalse($this->mirror->followInstance($this->term));
		self::assertSame('2026-01-01', $this->objects->get('case', 'case-1')['deadline']);
	}//end testAnAgreeingCaseIsSettledToo()

	/**
	 * A save of the case in between (it asks deadlineFor()) makes the next follow read again.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	public function testASaveOfTheCaseInBetweenIsNotSkipped(): void {
		$this->mirror->followInstance($this->term);

		$this->staleCase();
		self::assertSame('2026-11-12', $this->mirror->deadlineFor('case-1'));
		self::assertTrue($this->mirror->followInstance($this->term), 'After a case save the follow reads and writes again.');
		self::assertSame('2026-11-12', $this->objects->get('case', 'case-1')[CaseDeadlineMirror::FIELD]);
	}//end testASaveOfTheCaseInBetweenIsNotSkipped()

	/**
	 * A term followed before it is stored (a system operation) makes the next follow read again.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	public function testAnIncomingTermInBetweenIsNotSkipped(): void {
		$this->mirror->followInstance($this->term);

		$this->mirror->followIncoming(['case' => 'case-1', 'kind' => 'planned', 'endDateCurrent' => '2026-10-01'], '');
		$this->mirror->followIncoming(array_merge($this->term, ['endDateCurrent' => '2026-11-12']), 't1');

		$this->staleCase();
		self::assertTrue($this->mirror->followInstance($this->term), 'After an incoming term the follow reads and writes again.');
	}//end testAnIncomingTermInBetweenIsNotSkipped()

	/**
	 * A changed instance, another instance, or one without a uuid is always followed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	public function testOnlyTheIdenticalInstanceIsSkipped(): void {
		$this->mirror->followInstance($this->term);

		$this->staleCase();
		$moved = array_merge($this->term, ['status' => 'paused']);
		self::assertTrue($this->mirror->followInstance($moved), 'A changed status is a new save: followed.');

		$this->staleCase();
		$withoutUuid = $moved;
		unset($withoutUuid['id']);
		self::assertTrue($this->mirror->followInstance($withoutUuid), 'Without a uuid nothing is remembered.');

		$this->staleCase();
		self::assertTrue($this->mirror->followInstance(array_merge($moved, ['id' => 't2'])), 'Another instance: followed.');
	}//end testOnlyTheIdenticalInstanceIsSkipped()

	/**
	 * A follow that could not write remembers nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	public function testAMissingCaseIsNotRemembered(): void {
		$term = array_merge($this->term, ['case' => 'case-2']);
		$this->objects->seed('deadlineInstance', array_merge($term, ['id' => 't9']));
		$term['id'] = 't9';
		self::assertFalse($this->mirror->followInstance($term));

		$this->objects->seed('case', ['id' => 'case-2', 'deadline' => '2026-01-01']);
		self::assertTrue($this->mirror->followInstance($term), 'The case exists now: followed.');
	}//end testAMissingCaseIsNotRemembered()
}//end class
