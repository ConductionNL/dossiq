<?php

/**
 * Coverage of TermExtensionActs: the notice sender, a refusal and the failures
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-5
 * @spec openspec/specs/burger-notifications/spec.md#requirement-an-extension-reaches-the-requester-with-its-reason-req-wrn-005
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\TermExtensionActs;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\CaseTypeTermInterface;
use OCA\Dossiq\Kernel\Contracts\ExtensionNoticeInterface;
use OCP\AppFramework\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The term extension: who tells the requester, and the answers of a refused or failed extension.
 *
 *
 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-5
 */
#[CoversClass(\OCA\Dossiq\Controller\Support\TermExtensionActs::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
final class TermExtensionActsCoverageTest extends TestCase {

	/**
	 * A wired sender tells the requester the case, the term, the reason and the new end, and its answer is merged in.
	 *
	 * @return void
	 */
	public function testAWiredSenderTellsTheRequester(): void {
		$deadlines = $this->createMock(originalClassName: CaseTypeTermInterface::class);
		$deadlines->expects($this->once())->method('extendTermOfCase')->with('woo-verzoek', 'c-1', 'complex request', 'woo')->willReturn(
			['caseId' => 'c-1', 'termInstanceId' => 't-7', 'extensionReason' => 'complex request', 'deadline' => '2026-12-30']
		);
		$notice = ['noticeStatus' => 'sent', 'noticeChannel' => 'email', 'noticeReasonCode' => '', 'noticeReason' => ''];
		$sender = $this->createMock(originalClassName: ExtensionNoticeInterface::class);
		$sender->expects($this->once())->method('tell')->with('c-1', 't-7', 'complex request', '2026-12-30')->willReturn($notice);

		$response = (new TermExtensionActs(deadlineService: $deadlines, extensionNotice: $sender))
			->extend(caseId: 'c-1', reason: 'complex request');

		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(
			expected: ['caseId' => 'c-1', 'termInstanceId' => 't-7', 'extensionReason' => 'complex request', 'deadline' => '2026-12-30'] + $notice,
			actual: $response->getData()
		);
	}//end testAWiredSenderTellsTheRequester()

	/**
	 * When the term engine already told the requester, the sender is not asked again and its answer is passed on.
	 *
	 * @return void
	 */
	public function testARequesterAlreadyToldIsNotToldTwice(): void {
		$deadlines = $this->createMock(originalClassName: CaseTypeTermInterface::class);
		$deadlines->method('extendTermOfCase')->willReturn(['caseId' => 'c-1', 'noticeStatus' => 'sent', 'noticeChannel' => 'post']);
		$sender = $this->createMock(originalClassName: ExtensionNoticeInterface::class);
		$sender->expects($this->never())->method('tell');

		$data = (new TermExtensionActs(deadlineService: $deadlines, extensionNotice: $sender))
			->extend(caseId: 'c-1', reason: 'x')->getData();

		self::assertSame(expected: ['sent', 'post'], actual: [$data['noticeStatus'], $data['noticeChannel']]);
	}//end testARequesterAlreadyToldIsNotToldTwice()

	/**
	 * A second extension answers the rule, its sentence and its status.
	 *
	 * @return void
	 */
	public function testASecondExtensionAnswersTheRule(): void {
		$deadlines = $this->createMock(originalClassName: CaseTypeTermInterface::class);
		$deadlines->method('extendTermOfCase')->willThrowException(
			new RefusedException(rule: 'term-already-extended', sentence: 'Already extended.', status: Http::STATUS_CONFLICT)
		);

		$response = (new TermExtensionActs(deadlineService: $deadlines))->extend(caseId: 'c-1', reason: 'x');

		self::assertSame(
			expected: [Http::STATUS_CONFLICT, ['error' => 'term-already-extended', 'message' => 'Already extended.']],
			actual: [$response->getStatus(), $response->getData()]
		);
	}//end testASecondExtensionAnswersTheRule()

	/**
	 * A bad reason is a 400 and any other failure a 500, both carrying the message.
	 *
	 * @return void
	 */
	public function testABadReasonIs400AndAFailure500(): void {
		$deadlines = $this->createMock(originalClassName: CaseTypeTermInterface::class);
		$deadlines->method('extendTermOfCase')->willReturnOnConsecutiveCalls(
			$this->throwException(exception: new \InvalidArgumentException('reason required')),
			$this->throwException(exception: new \RuntimeException('store down'))
		);
		$acts = new TermExtensionActs(deadlineService: $deadlines);

		$bad = $acts->extend(caseId: 'c-1', reason: '');
		$failed = $acts->extend(caseId: 'c-1', reason: 'x');

		self::assertSame(
			expected: [
				[Http::STATUS_BAD_REQUEST, ['error' => 'reason required']],
				[Http::STATUS_INTERNAL_SERVER_ERROR, ['error' => 'store down']],
			],
			actual: [[$bad->getStatus(), $bad->getData()], [$failed->getStatus(), $failed->getData()]]
		);
	}//end testABadReasonIs400AndAFailure500()
}//end class
