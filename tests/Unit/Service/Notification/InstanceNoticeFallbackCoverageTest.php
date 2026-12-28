<?php

/**
 * InstanceNoticeFallback unreadable status and case type tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Notification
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
 *
 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-declared-moment-without-a-case-type-template-gets-the-instance-text-req-ntx-002
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Notification;

use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Service\Notification\ApplicantMessage;
use OCA\Dossiq\Service\Notification\InstanceNoticeFallback;
use OCA\Dossiq\Service\Notification\MessageMoments;
use OCA\Dossiq\Service\Transitions\CaseStatusStore;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A status that cannot be named goes out unnamed; a case type that cannot be read sends nothing.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Notification\InstanceNoticeFallback::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReferenceId::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\CaseTypeHandling::class)]
class InstanceNoticeFallbackCoverageTest extends TestCase {

	/**
	 * The case types.
	 *
	 * @var CaseTypeResolverInterface&MockObject
	 */
	private CaseTypeResolverInterface $caseTypes;

	/**
	 * The applicant messages.
	 *
	 * @var ApplicantMessage&MockObject
	 */
	private ApplicantMessage $messages;

	/**
	 * The status store.
	 *
	 * @var CaseStatusStore&MockObject
	 */
	private CaseStatusStore $statuses;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Build the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->caseTypes = $this->createMock(originalClassName: CaseTypeResolverInterface::class);
		$this->messages = $this->createMock(originalClassName: ApplicantMessage::class);
		$this->statuses = $this->createMock(originalClassName: CaseStatusStore::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * The fallback under test.
	 *
	 * @return InstanceNoticeFallback
	 */
	private function fallback(): InstanceNoticeFallback {
		return new InstanceNoticeFallback(
			caseTypes: $this->caseTypes,
			messages: $this->messages,
			statuses: $this->statuses,
			logger: $this->logger
		);
	}//end fallback()

	/**
	 * Without a status, or with one the store cannot name, the status in the text is empty.
	 *
	 * @return void
	 */
	public function testAnUnnamedStatusGoesOutEmpty(): void {
		$this->caseTypes->method('effectiveCaseType')->willReturn(['id' => 'ct-1']);
		$this->messages->method('declares')->willReturn(true);
		$this->statuses->expects($this->once())
			->method('lookupStatusName')
			->with('st-9')
			->willThrowException(new RuntimeException('status gone'));
		$statuses = [];
		$this->messages->method('send')->willReturnCallback(
			static function (array $case, array $caseType, string $moment, string $template, array $context) use (&$statuses): array {
				$statuses[] = $context['status'];
				return ['sent' => true];
			}
		);

		$fallback = $this->fallback();
		$base = ['id' => 'case-1', 'caseType' => 'ct-1'];
		$this->assertTrue(condition: $fallback->send(case: $base, moment: MessageMoments::STATUS_CHANGED, occurrence: 'a'));
		$this->assertTrue(condition: $fallback->send(case: $base + ['status' => 'st-9'], moment: MessageMoments::STATUS_CHANGED, occurrence: 'b'));

		$this->assertSame(expected: ['', ''], actual: $statuses);
	}//end testAnUnnamedStatusGoesOutEmpty()

	/**
	 * A case type that cannot be read is logged and nothing is sent.
	 *
	 * @return void
	 */
	public function testAnUnreadableCaseTypeSendsNothing(): void {
		$this->caseTypes->method('effectiveCaseType')->willThrowException(new RuntimeException('register down'));
		$this->logger->expects($this->once())
			->method('warning')
			->with(
				'Dossiq message moment: the case type could not be read',
				['caseType' => 'ct-1', 'error' => 'register down']
			);
		$this->messages->expects($this->once())->method('declares')->with([], 'status-changed')->willReturn(false);
		$this->messages->expects($this->never())->method('send');

		$this->assertFalse(
			condition: $this->fallback()->send(case: ['id' => 'case-1', 'caseType' => 'ct-1'], moment: MessageMoments::STATUS_CHANGED, occurrence: 'a')
		);
	}//end testAnUnreadableCaseTypeSendsNothing()
}//end class
