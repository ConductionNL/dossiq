<?php

/**
 * A required field left empty knowingly: recorded, named, and never hidden.
 *
 * A phone intake cannot always be complete, and refusing it loses the case.
 * What the case must not do is report itself complete, and what an act that
 * needs the missing data must not do is proceed.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Lifecycle\CaseDeclaredFields;
use OCA\Dossiq\Service\Lifecycle\CaseIncompleteness;
use OCA\Dossiq\Service\Lifecycle\CaseJournal;
use OCA\Dossiq\Service\Transitions\CaseStatusStore;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Recording incompleteness, and refusing what needs the data.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Lifecycle\CaseIncompleteness::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Service\Lifecycle\CaseJournal::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\RowList::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SessionUid::class)]
class CaseIncompletenessTest extends TestCase {

	/**
	 * The case as the store currently holds it.
	 *
	 * @var array<string, mixed>
	 */
	private array $case;

	/**
	 * The store.
	 *
	 * @var CaseStatusStore&MockObject
	 */
	private CaseStatusStore $store;

	/**
	 * The service under test.
	 *
	 * @var CaseIncompleteness
	 */
	private CaseIncompleteness $incompleteness;

	/**
	 * A case created over the phone with one required field empty.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->case = ['id' => 'case-1', 'caseType' => 'ct-1'];

		$this->store = $this->createMock(originalClassName: CaseStatusStore::class);
		$this->store->method('loadCase')->willReturnCallback(fn (): array => $this->case);
		$this->store->method('saveCase')->willReturnCallback(
			function (array $case): array {
				$this->case = $case;
				return $case;
			}
		);

		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('ahmed');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$this->incompleteness = new CaseIncompleteness(
			store: $this->store,
			journal: new CaseJournal(userSession: $session),
		);
	}//end setUp()

	/**
	 * The case is created, and it reads incomplete naming the field.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testAPhoneIntakeIsKeptAndNamesWhatIsMissing(): void {
		$answer = $this->incompleteness->record(caseId: 'case-1', missing: ['applicantAddress']);

		$this->assertTrue(condition: $answer['incomplete']);
		$this->assertSame(expected: ['applicantAddress'], actual: $answer['missingFields']);
		$this->assertTrue(condition: $this->case['isIncomplete']);
		$this->assertSame(expected: ['applicantAddress'], actual: $this->incompleteness->missingOn(case: $this->case));
	}//end testAPhoneIntakeIsKeptAndNamesWhatIsMissing()

	/**
	 * A case with nothing missing does not report itself incomplete.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testACompleteCaseReadsComplete(): void {
		$answer = $this->incompleteness->record(caseId: 'case-1', missing: []);

		$this->assertFalse(condition: $answer['incomplete']);
		$this->assertFalse(condition: $this->case['isIncomplete']);
	}//end testACompleteCaseReadsComplete()

	/**
	 * Blank and duplicated field names are dropped rather than stored.
	 *
	 * A refusal naming the same field twice, or naming an empty string, is a
	 * refusal a handler cannot act on.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testTheNamedFieldsAreCleanedUp(): void {
		$answer = $this->incompleteness->record(
			caseId: 'case-1',
			missing: ['applicantAddress', '  ', 'applicantAddress', ' bsn '],
		);

		$this->assertSame(expected: ['applicantAddress', 'bsn'], actual: $answer['missingFields']);
	}//end testTheNamedFieldsAreCleanedUp()

	/**
	 * An act that needs a missing field is refused, and the refusal names it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testAnActThatNeedsTheFieldIsRefusedByName(): void {
		$this->incompleteness->record(caseId: 'case-1', missing: ['applicantAddress']);

		try {
			$this->incompleteness->requireFields(case: $this->case, needs: ['applicantAddress']);
			$this->fail(message: 'sending a besluit to an address nobody has must be refused');
		} catch (RefusedException $e) {
			$this->assertSame(expected: 'incomplete-case', actual: $e->getRule());
			$this->assertStringContainsString(needle: 'applicantAddress', haystack: $e->getSentence());
		}
	}//end testAnActThatNeedsTheFieldIsRefusedByName()

	/**
	 * An act that needs a different field is not refused.
	 *
	 * The control: incompleteness blocks the acts that need the data and NOT
	 * everything, or the feature is just a broken case.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testAnActThatNeedsSomethingElseStillRuns(): void {
		$this->incompleteness->record(caseId: 'case-1', missing: ['applicantAddress']);

		$this->incompleteness->requireFields(case: $this->case, needs: ['bsn']);
		$this->addToAssertionCount(count: 1);
	}//end testAnActThatNeedsSomethingElseStillRuns()

	/**
	 * Finishing asks about everything a case is missing: a case missing any
	 * field is refused with every one named, and a complete case passes.
	 *
	 * @return void
	 */
	public function testRequireCompleteNamesEveryMissingField(): void {
		try {
			$this->incompleteness->requireComplete(case: ['missingFields' => ['applicantAddress', ' bsn ']]);
			$this->fail(message: 'finishing a case that is missing data must be refused');
		} catch (RefusedException $e) {
			$this->assertSame(expected: 'incomplete-case', actual: $e->getRule());
			$this->assertSame(expected: 'This case is missing applicantAddress, bsn.', actual: $e->getSentence());
			$this->assertSame(expected: RefusedException::STATUS_UNPROCESSABLE, actual: $e->getStatus());
		}

		$this->incompleteness->requireComplete(case: ['missingFields' => '[]']);
		$this->incompleteness->requireComplete(case: []);
		$this->addToAssertionCount(count: 1);
	}//end testRequireCompleteNamesEveryMissingField()

	/**
	 * A case whose missing-field list will not parse reads as complete.
	 *
	 * Reading unparseable as "everything is missing" would block every act on
	 * a case whose record was written by something else, which is a worse
	 * answer than treating the record as absent.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testAnUnreadableRecordIsNotAnAccusation(): void {
		$this->assertSame(expected: [], actual: $this->incompleteness->missingOn(case: ['missingFields' => 'not json']));
	}//end testAnUnreadableRecordIsNotAnAccusation()

	/**
	 * A field the case does not declare is refused with 400, and nothing is stored.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testAnUndeclaredFieldIsRefused(): void {
		$declared = $this->createMock(originalClassName: CaseDeclaredFields::class);
		$declared->method('namesFor')->willReturn(['description', 'applicantAddress']);
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('ahmed');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$incompleteness = new CaseIncompleteness(
			store: $this->store,
			journal: new CaseJournal(userSession: $session),
			declared: $declared,
		);

		try {
			$incompleteness->record(caseId: 'case-1', missing: ['bogusfield']);
			$this->fail(message: 'An undeclared field must be refused.');
		} catch (RefusedException $e) {
			$this->assertSame(expected: 'field-not-declared', actual: $e->getRule());
			$this->assertSame(expected: 400, actual: $e->getStatus());
		}

		$this->assertArrayNotHasKey(key: 'isIncomplete', array: $this->case);

		$answer = $incompleteness->record(caseId: 'case-1', missing: ['description']);
		$this->assertSame(expected: ['description'], actual: $answer['missingFields']);
	}//end testAnUndeclaredFieldIsRefused()

	/**
	 * A case whose declared fields cannot be read is not refused: any name is kept.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testAnUnreadableDeclarationRefusesNothing(): void {
		$declared = $this->createMock(originalClassName: CaseDeclaredFields::class);
		$declared->method('namesFor')->willReturn(null);
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('ahmed');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$incompleteness = new CaseIncompleteness(
			store: $this->store,
			journal: new CaseJournal(userSession: $session),
			declared: $declared,
		);

		$answer = $incompleteness->record(caseId: 'case-1', missing: ['anyField']);

		$this->assertSame(expected: ['anyField'], actual: $answer['missingFields']);
		$this->assertTrue(condition: $this->case['isIncomplete']);
	}//end testAnUnreadableDeclarationRefusesNothing()
}//end class
