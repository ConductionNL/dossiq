<?php

/**
 * CaseDeadlineMirror created-case unit tests.
 *
 * A new case's first term is followed onto it right after the case is
 * stored. That follow compares against the case as created instead of
 * reading it back, once, and only while nothing saved the case since; a
 * created copy that disagrees is never trusted.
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
class CaseDeadlineMirrorCreatedCaseTest extends TestCase {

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
	 * The new case's statutory term.
	 *
	 * @var array<string, mixed>
	 */
	private array $term = [
		'id' => 't1',
		'case' => 'case-1',
		'kind' => 'statutory',
		'status' => 'lopend',
		'startDate' => '2026-12-01T09:00:00+01:00',
		'endDateCurrent' => '2027-01-26',
	];

	/**
	 * The case as its create stored it: carrying the term's end as deadline and mirror.
	 *
	 * @var array<string, mixed>
	 */
	private array $created = [
		'id' => 'case-1',
		'deadline' => '2027-01-26',
		CaseDeadlineMirror::FIELD => '2027-01-26',
	];

	/**
	 * Wire the mirror over a store holding the case's term and a case that disagrees.
	 *
	 * The stored case disagrees on purpose: a follow that reads it writes it,
	 * so an unchanged case proves the follow did not read it.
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

		$this->objects->seed('case', ['id' => 'case-1', 'deadline' => '2026-01-01']);
		$this->objects->seed('deadlineInstance', $this->term);
	}//end setUp()

	/**
	 * The stored case's mirror of its statutory deadline, the field a follow writes; '' when never written.
	 *
	 * @return string
	 */
	private function storedMirror(): string {
		return (string)($this->objects->get('case', 'case-1')[CaseDeadlineMirror::FIELD] ?? '');
	}//end storedMirror()

	/**
	 * A case created agreeing with its term is not read back by the first follow.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	public function testACreatedCaseThatAgreesIsNotReadBack(): void {
		$this->mirror->caseCreated('case-1', $this->created);

		self::assertFalse($this->mirror->followInstance($this->term));
		self::assertSame('', $this->storedMirror(), 'Not read, so not written.');
	}//end testACreatedCaseThatAgreesIsNotReadBack()

	/**
	 * A created case that disagrees is not trusted: the case is read and written as before.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	public function testACreatedCaseThatDisagreesIsReadAndWritten(): void {
		$this->mirror->caseCreated('case-1', ['deadline' => '2027-01-26']);

		self::assertTrue($this->mirror->followInstance($this->term));
		self::assertSame('2027-01-26', $this->objects->get('case', 'case-1')[CaseDeadlineMirror::FIELD]);
	}//end testACreatedCaseThatDisagreesIsReadAndWritten()

	/**
	 * The created copy serves one follow only.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	public function testTheCreatedCaseServesOneFollow(): void {
		$this->mirror->caseCreated('case-1', $this->created);

		self::assertFalse($this->mirror->follow('case-1'));
		self::assertTrue($this->mirror->follow('case-1'), 'The second follow reads the case and writes it.');
		self::assertSame('2027-01-26', $this->storedMirror());
	}//end testTheCreatedCaseServesOneFollow()

	/**
	 * A save of the case after it was created drops the created copy.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	public function testASaveOfTheCaseDropsTheCreatedCopy(): void {
		$this->mirror->caseCreated('case-1', $this->created);
		$this->mirror->deadlineFor('case-1');

		self::assertTrue($this->mirror->followInstance($this->term));
		self::assertSame('2027-01-26', $this->storedMirror());
	}//end testASaveOfTheCaseDropsTheCreatedCopy()

	/**
	 * A created event that arrives after the case was already saved is not taken.
	 *
	 * The created copy could be older than what is stored by then.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	public function testACreatedCaseAfterASaveIsNotTaken(): void {
		$this->mirror->deadlineFor('case-1');
		$this->mirror->caseCreated('case-1', $this->created);

		self::assertTrue($this->mirror->followInstance($this->term));
		self::assertSame('2027-01-26', $this->storedMirror());
	}//end testACreatedCaseAfterASaveIsNotTaken()

	/**
	 * A term followed before it is stored drops the created copy too.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	public function testAnIncomingTermDropsTheCreatedCopy(): void {
		$this->mirror->caseCreated('case-1', $this->created);
		$this->mirror->followIncoming($this->term, 't1');
		$this->objects->seed('case', ['id' => 'case-1', 'deadline' => '2026-01-01']);

		self::assertTrue($this->mirror->followInstance($this->term), 'The case is read again, and written.');
	}//end testAnIncomingTermDropsTheCreatedCopy()

	/**
	 * Without a statutory term the created copy changes nothing: no deadline, no write.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	public function testWithoutATermNothingIsWritten(): void {
		$this->objects->seed('case', ['id' => 'case-2', 'deadline' => '2026-01-01']);
		$this->mirror->caseCreated('case-2', ['deadline' => '2026-01-01']);

		self::assertFalse($this->mirror->follow('case-2'));
		self::assertSame('2026-01-01', $this->objects->get('case', 'case-2')['deadline']);
	}//end testWithoutATermNothingIsWritten()
}//end class
