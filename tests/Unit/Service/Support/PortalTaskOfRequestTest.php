<?php

/**
 * Unit tests for the portal task of a stored request.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/termijn-pause-extension/spec.md#requirement-an-aanvullingsverzoek-is-a-task-in-the-residents-portal-req-avr-06
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Support;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\ResidentQuestionTaskInterface;
use OCA\Dossiq\Service\Support\PortalTaskOfRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Support\PortalTaskOfRequest::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
class PortalTaskOfRequestTest extends TestCase {

	/**
	 * The task asks what is missing, on which case, by when, and is remembered on the request.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testRaisesTheQuestionAndRemembersTheTask(): void {
		$asked = [];
		$portal = $this->createMock(originalClassName: ResidentQuestionTaskInterface::class);
		$portal->method('raise')->willReturnCallback(
			function (array $question, string $actor) use (&$asked): ?string {
				$asked[] = [$question, $actor];
				return 'task-1';
			}
		);
		$remembered = [];
		$task = new PortalTaskOfRequest(portalTask: $portal, logger: new NullLogger(), source: 'src');

		$request = $task->raise(
			written: [
				'uuid'           => ' avr-1 ',
				'case'           => 'case-1',
				'portalSubject'  => 'person:1',
				'hersteltermijn' => '2026-12-14',
				'missingItems'   => [['item' => 'Foto'], ['Bouwtekening']],
			],
			actor: 'handler1',
			remember: function (array $changes, string $id) use (&$remembered): array {
				$remembered[] = [$changes, $id];
				return $changes;
			}
		);

		$question = [
			'id'            => 'avr-1',
			'case'          => 'case-1',
			'portalSubject' => 'person:1',
			'title'         => 'Vul uw aanvraag aan',
			'items'         => ['Foto', 'Bouwtekening'],
			'due'           => '2026-12-14',
			'source'        => 'src',
		];
		self::assertSame(expected: [[$question, 'handler1']], actual: $asked);
		self::assertSame(expected: [[['portalTask' => 'task-1'], 'avr-1']], actual: $remembered);
		self::assertSame(expected: 'task-1', actual: $request['portalTask']);
	}//end testRaisesTheQuestionAndRemembersTheTask()

	/**
	 * No portal, no task raised, a request without an id, or a refused write: the request comes back as written.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testEveryMissLeavesTheRequestAsWritten(): void {
		$written = ['id' => 'avr-1', 'missingItems' => []];
		$never = function (): array {
			self::fail(message: 'nothing is remembered');
		};
		$refuse = static function (): array {
			throw new RefusedException(rule: 'x', sentence: 'Not written.', status: RefusedException::STATUS_INDETERMINATE);
		};

		$noPortal = new PortalTaskOfRequest(portalTask: null, logger: new NullLogger(), source: 's');
		self::assertSame(expected: $written, actual: $noPortal->raise(written: $written, actor: 'a', remember: $never));
		self::assertSame(expected: $written, actual: $this->raising(answer: null)->raise(written: $written, actor: 'a', remember: $never));
		$noId = $this->raising(answer: 'task-1')->raise(written: ['missingItems' => []], actor: 'a', remember: $never);
		self::assertSame(expected: ['missingItems' => []], actual: $noId);
		self::assertSame(expected: $written, actual: $this->raising(answer: 'task-1')->raise(written: $written, actor: 'a', remember: $refuse));
	}//end testEveryMissLeavesTheRequestAsWritten()

	/**
	 * Only a write that moves the request out of `open` closes its task, with the stored task id.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testClosesOnlyWhenTheRequestLeavesOpen(): void {
		$closed = [];
		$portal = $this->createMock(originalClassName: ResidentQuestionTaskInterface::class);
		$portal->method('close')->willReturnCallback(
			function (string $taskUuid, string $reason, string $source) use (&$closed): bool {
				$closed[] = [$taskUuid, $reason, $source];
				return true;
			}
		);
		$task = new PortalTaskOfRequest(portalTask: $portal, logger: new NullLogger(), source: 'src');

		$task->closeIfLeftOpen(changes: ['hersteltermijn' => '2026-12-14'], patched: ['portalTask' => 'task-1']);
		$task->closeIfLeftOpen(changes: ['state' => 'open'], patched: ['portalTask' => 'task-1']);
		$task->closeIfLeftOpen(changes: ['state' => 'withdrawn'], patched: ['portalTask' => 'task-1']);
		$noPortal = new PortalTaskOfRequest(portalTask: null, logger: new NullLogger(), source: 'src');
		$noPortal->closeIfLeftOpen(changes: ['state' => 'answered'], patched: []);

		self::assertSame(expected: [['task-1', 'The aanvullingsverzoek is withdrawn in dossiq.', 'src']], actual: $closed);
	}//end testClosesOnlyWhenTheRequestLeavesOpen()

	/**
	 * A portal task that raises with the given answer.
	 *
	 * @param string|null $answer The raised task id, or null.
	 *
	 * @return PortalTaskOfRequest The task of a request.
	 */
	private function raising(?string $answer): PortalTaskOfRequest {
		$portal = $this->createMock(originalClassName: ResidentQuestionTaskInterface::class);
		$portal->method('raise')->willReturn($answer);

		return new PortalTaskOfRequest(portalTask: $portal, logger: new NullLogger(), source: 's');
	}//end raising()
}//end class
