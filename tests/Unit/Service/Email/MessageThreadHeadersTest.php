<?php

/**
 * A saved e-mail's threading headers place it in its conversation.
 *
 * The parent ids drop the message's own id and empty ids and list each id once,
 * references first; the root is the oldest reference, else what the message
 * answers, else its own id.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/woo-case-type/spec.md#requirement-collected-e-mails-are-grouped-into-the-conversation-they-belong-to-req-wrc-006
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Email;

use OCA\Dossiq\Service\Email\MessageThreadHeaders;
use PHPUnit\Framework\TestCase;

class MessageThreadHeadersTest extends TestCase {

	public function testParentIdsListReferencesThenRepliesEachOnce(): void {
		$headers = new MessageThreadHeaders(
			messageId: 'c@x',
			inReplyTo: ['b@x', 'a@x'],
			references: ['a@x', 'b@x']
		);

		$this->assertSame(['a@x', 'b@x'], $headers->parentIds());
	}

	public function testParentIdsLeaveOutEmptyIdsAndTheMessagesOwnId(): void {
		$headers = new MessageThreadHeaders(
			messageId: 'c@x',
			inReplyTo: ['', 'c@x'],
			references: ['a@x', 'c@x']
		);

		$this->assertSame(['a@x'], $headers->parentIds());
	}

	public function testRootIsTheOldestReference(): void {
		$headers = new MessageThreadHeaders(messageId: 'c@x', inReplyTo: ['b@x'], references: ['a@x', 'b@x']);

		$this->assertSame('a@x', $headers->rootId());
	}

	public function testRootFallsBackToWhatTheMessageAnswersThenItsOwnId(): void {
		$this->assertSame('b@x', (new MessageThreadHeaders(messageId: 'c@x', inReplyTo: ['b@x']))->rootId());
		$this->assertSame('c@x', (new MessageThreadHeaders(messageId: 'c@x'))->rootId());
		$this->assertSame('', (new MessageThreadHeaders())->rootId());
	}

	public function testIsEmptyOnlyWhenNoThreadingIdIsPresent(): void {
		$this->assertTrue((new MessageThreadHeaders(sentAt: '2026-01-01T00:00:00Z'))->isEmpty());
		$this->assertFalse((new MessageThreadHeaders(messageId: 'c@x'))->isEmpty());
		$this->assertFalse((new MessageThreadHeaders(messageId: 'c@x', references: ['a@x']))->isEmpty());
	}
}
