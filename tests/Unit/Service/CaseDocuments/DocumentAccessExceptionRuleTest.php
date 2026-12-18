<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/document-access-exception/spec.md#requirement-a-document-with-an-exception-is-readable-only-by-its-listed-people-the-cases-handler-and-administrators
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDocuments;

use OCA\Dossiq\Listener\FileRestrictionAdmitListener;
use OCA\Dossiq\Service\Access\CaseAccessQuestion;
use OCA\Dossiq\Service\CaseDocuments\AccessExceptionNames;
use OCA\Dossiq\Service\CaseDocuments\DocumentAccessExceptionRule;
use OCA\Dossiq\Service\CaseDocuments\DocumentCaseWriteGuard;
use OCA\Dossiq\Service\CaseDocuments\DossierUploadHandler;
use OCA\Dossiq\Service\CaseDocuments\FileDocumentLookup;
use OCP\IGroup;
use OCA\Dossiq\Service\CaseDocuments\DocumentCaseIds;
use OCP\EventDispatcher\Event;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Who reads a document that names its readers, and who OpenRegister is told to admit to its file.
 *
 * @spec openspec/specs/document-access-exception/spec.md#requirement-a-document-with-an-exception-is-readable-only-by-its-listed-people-the-cases-handler-and-administrators
 */
class DocumentAccessExceptionRuleTest extends TestCase {

	private DocumentCaseIds&MockObject $store;

	private DocumentAccessExceptionRule $rule;

	/**
	 * The restricted document.
	 *
	 * @var array<string, mixed>
	 */
	private array $record = [
		'id' => 'doc-offerte',
		'accessException' => ['users' => ['pieter'], 'groups' => ['woo-team'], 'reason' => 'Prijzen'],
	];

	protected function setUp(): void {
		parent::setUp();
		$this->store = $this->createMock(DocumentCaseIds::class);
		$this->store->method('caseIdsOf')->willReturn(['case-1']);
		$cases = $this->createMock(CaseAccessQuestion::class);
		$cases->method('allowsHandle')->willReturnCallback(
			static fn (string $caseId, IUser $user): bool => $caseId === 'case-1' && in_array($user->getUID(), ['hanna', 'root'], true)
		);
		$this->rule = new DocumentAccessExceptionRule(caseIds: $this->store, cases: $cases);
	}//end setUp()

	/**
	 * A user.
	 *
	 * @param string $uid The uid.
	 *
	 * @return IUser&MockObject
	 */
	private function user(string $uid): IUser&MockObject {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);

		return $user;
	}//end user()

	public function testAnExceptionThatNamesNobodyIsNone(): void {
		$record = ['id' => 'x', 'accessException' => ['users' => [' '], 'groups' => [], 'reason' => 'r']];

		$this->assertNull($this->rule->exceptionOf(record: $record));
	}//end testAnExceptionThatNamesNobodyIsNone()

	public function testOnlyWhoMayChangeACaseOfTheDocumentHandlesIt(): void {
		foreach (['hanna' => true, 'root' => true, 'anna' => false, 'pieter' => false] as $uid => $handles) {
			$this->assertSame($handles, $this->rule->handlesACaseOf(user: $this->user($uid), documentId: 'doc-offerte'), $uid);
		}
	}//end testOnlyWhoMayChangeACaseOfTheDocumentHandlesIt()

	public function testTheVerdictIsAskedOncePerUserAndDocument(): void {
		$store = $this->createMock(DocumentCaseIds::class);
		$store->expects($this->exactly(2))->method('caseIdsOf')->willReturn(['case-1']);
		$cases = $this->createMock(CaseAccessQuestion::class);
		$cases->method('allowsHandle')->willReturnCallback(static fn (string $caseId, IUser $user): bool => $user->getUID() === 'hanna');
		$rule = new DocumentAccessExceptionRule(caseIds: $store, cases: $cases);

		$this->assertTrue($rule->handlesACaseOf(user: $this->user('hanna'), documentId: 'doc-offerte'));
		$this->assertTrue($rule->handlesACaseOf(user: $this->user('hanna'), documentId: 'doc-offerte'));
		$this->assertFalse($rule->handlesACaseOf(user: $this->user('anna'), documentId: 'doc-offerte'));
		$this->assertFalse($rule->handlesACaseOf(user: $this->user('anna'), documentId: 'doc-offerte'));
	}//end testTheVerdictIsAskedOncePerUserAndDocument()

	public function testAFailingCaseLookupRefuses(): void {
		$store = $this->createMock(DocumentCaseIds::class);
		$store->method('caseIdsOf')->willThrowException(new RuntimeException('OpenRegister down'));
		$rule = new DocumentAccessExceptionRule(
			caseIds: $store,
			cases: $this->createMock(CaseAccessQuestion::class),
		);

		$this->assertFalse($rule->handlesACaseOf(user: $this->user('hanna'), documentId: 'doc-offerte'));
	}//end testAFailingCaseLookupRefuses()

	/**
	 * OpenRegister's event, as a double carrying the same methods.
	 *
	 * @param int    $fileId The file.
	 * @param string $uid    The person asking.
	 *
	 * @return Event
	 */
	private function admitEvent(int $fileId, string $uid): Event {
		if (class_exists(FileRestrictionAdmitListener::EVENT) === false) {
			eval('namespace OCA\OpenRegister\Event; class FileRestrictionAdmitEvent extends \OCP\EventDispatcher\Event {'
				. ' private bool $admitted = false;'
				. ' public function __construct(private int $fileId, private string $userId, private array $restriction = []) {}'
				. ' public function getFileId(): int { return $this->fileId; }'
				. ' public function getUserId(): string { return $this->userId; }'
				. ' public function admit(): void { $this->admitted = true; }'
				. ' public function isAdmitted(): bool { return $this->admitted; } }');
		}

		$class = FileRestrictionAdmitListener::EVENT;

		return new $class($fileId, $uid, ['users' => ['pieter'], 'groups' => ['woo-team']]);
	}//end admitEvent()

	public function testOpenRegisterIsToldToAdmitTheHandlerAndNobodyElse(): void {
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(fn (string $uid): IUser => $this->user($uid));
		$files = $this->createMock(FileDocumentLookup::class);
		$files->method('recordIdOfFile')->willReturnCallback(static fn (int $fileId): string => $fileId === 42 ? 'doc-offerte' : '');
		$listener = new FileRestrictionAdmitListener(files: $files, rule: $this->rule, userManager: $users);

		$handler = $this->admitEvent(fileId: 42, uid: 'hanna');
		$reader = $this->admitEvent(fileId: 42, uid: 'anna');
		$otherFile = $this->admitEvent(fileId: 99, uid: 'hanna');
		$listener->handle($handler);
		$listener->handle($reader);
		$listener->handle($otherFile);

		$this->assertTrue($handler->isAdmitted());
		$this->assertFalse($reader->isAdmitted());
		$this->assertFalse($otherFile->isAdmitted());
	}//end testOpenRegisterIsToldToAdmitTheHandlerAndNobodyElse()
	public function testTheCardGetsTheDisplayNamesOfTheExceptionAndNothingForOtherRows(): void {
		$users = $this->createMock(IUserManager::class);
		$users->method('getDisplayName')->willReturnCallback(static fn (string $uid): ?string => $uid === 'pieter' ? 'Pieter Jansen' : null);
		$group = $this->createMock(IGroup::class);
		$group->method('getDisplayName')->willReturn('Woo-team');
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('get')->willReturn($group);

		$rows = (new AccessExceptionNames(userManager: $users, groupManager: $groups))->withNames(documents: [$this->record, ['id' => 'doc-verzoek']]);

		$this->assertSame(['Pieter Jansen', 'Woo-team'], $rows[0]['accessExceptionNames']);
		$this->assertArrayNotHasKey('accessExceptionNames', $rows[1]);
	}//end testTheCardGetsTheDisplayNamesOfTheExceptionAndNothingForOtherRows()

	public function testTheListingSaysPerDocumentWhetherTheCallerMayChangeItAskingEachCaseOnce(): void {
		$store = $this->createMock(DocumentCaseIds::class);
		$store->method('caseIdsOf')->willReturnCallback(
			static fn (string $id): array => ['doc-a' => ['case-1'], 'doc-b' => ['case-1', 'case-2'], 'doc-c' => []][$id]
		);
		$uploads = $this->createMock(DossierUploadHandler::class);
		$uploads->expects($this->exactly(2))->method('hasCaseUploadAccess')->willReturnCallback(
			static fn (IUser $user, string $caseId): bool => $caseId === 'case-1'
		);

		$verdicts = (new DocumentCaseWriteGuard(caseIds: $store, uploads: $uploads))
			->writableDocuments(user: $this->user('hanna'), documentIds: ['doc-a', 'doc-b', 'doc-c']);

		$this->assertSame(['doc-a' => true, 'doc-b' => false, 'doc-c' => true], $verdicts);
	}//end testTheListingSaysPerDocumentWhetherTheCallerMayChangeItAskingEachCaseOnce()
}//end class
