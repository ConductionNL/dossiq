<?php

/**
 * Tests for ExternalAdviceCompletion.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Advice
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
 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-an-advisory-body-with-a-portal-account-answers-through-the-portal-task-req-adv-task-08
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Advice;

use OCA\Dossiq\Service\Advice\ExternalAdviceCompletion;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Exception\TaskConflictException;
use OCA\OpenRegister\Exception\TaskValidationException;
use OCA\OpenRegister\Service\Portal\PortalCompletion;
use OCA\OpenRegister\Service\Portal\PortalSubject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Tests for {@see ExternalAdviceCompletion}.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Advice\ExternalAdviceCompletion::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalTaskSeam::class)]
final class ExternalAdviceCompletionTest extends TestCase {

	/**
	 * The advisory body's portal account completes its own advice task with its conclusion.
	 *
	 * @return void
	 */
	public function testThePortalSubjectAnswersItsOwnAdvice(): void {
		$portal = self::portal(task: self::openTask());
		$result = $this->service(portal: $portal)->complete(claims: ['sub' => 'welstand@example.org', 'audience' => 'supplier', 'trust' => 'low', 'organisation' => 'org', 'jti' => 's1'], request: ['taskId' => 'task-9', 'conclusion' => 'positive', 'comment' => ' Past in de straat. ']);

		$this->assertSame(expected: ['status' => 200, 'body' => ['task' => 'task-9', 'conclusion' => 'positive']], actual: $result);
		$this->assertSame(expected: 'welstand@example.org', actual: $portal->shown[0]->subjectRef);
		$call = $portal->completed[0];
		$this->assertSame(expected: 'dossiq', actual: $call['viaApp']);
		$this->assertSame(expected: 'task-9', actual: $call['uuid']);
		$this->assertInstanceOf(expected: PortalCompletion::class, actual: $call['completion']);
		$this->assertSame(expected: 'positive', actual: $call['completion']->outcome);
		$this->assertSame(expected: 'Past in de straat.', actual: $call['completion']->comment);
		$this->assertSame(expected: ['conclusion' => 'positive'], actual: $call['completion']->answers);
	}//end testThePortalSubjectAnswersItsOwnAdvice()

	/**
	 * Another portal subject cannot answer: the task reads as absent and stays open.
	 *
	 * @return void
	 */
	public function testAnotherSubjectCannotAnswer(): void {
		$portal = self::portal(task: self::openTask());
		$result = $this->service(portal: $portal)->complete(claims: ['sub' => 'iemand@example.org'], request: ['taskId' => 'task-9'] + self::answer());

		$this->assertSame(expected: ['status' => 404, 'body' => ['error' => 'not_found']], actual: $result);
		$this->assertSame(expected: [], actual: $portal->completed);
	}//end testAnotherSubjectCannotAnswer()

	/**
	 * A task of another kind, not external, or one the seam refuses is not an advice to give here.
	 *
	 * @return void
	 */
	public function testATaskThatIsNotAnExternalAdviceReadsAsAbsent(): void {
		foreach ([['kind' => 'inspection'], ['performerType' => 'user'], null] as $override) {
			$task = null;
			if ($override !== null) {
				$task = $override + self::openTask();
			}

			$portal = self::portal(task: $task);
			$result = $this->service(portal: $portal)->complete(claims: ['sub' => 'welstand@example.org'], request: ['taskId' => 'task-9'] + self::answer());

			$this->assertSame(expected: 404, actual: $result['status']);
			$this->assertSame(expected: [], actual: $portal->completed);
		}
	}//end testATaskThatIsNotAnExternalAdviceReadsAsAbsent()

	/**
	 * Without a subject, a task id or a listed conclusion nothing is read or written.
	 *
	 * @return void
	 */
	public function testIncompleteRequestsAreRefusedFirst(): void {
		$cases = [
			[['sub' => ''], 'task-9', ['conclusion' => 'positive'], 401],
			[['sub' => 'a b'], 'task-9', ['conclusion' => 'positive'], 401],
			[['sub' => 'welstand@example.org'], ' ', ['conclusion' => 'positive'], 400],
			[['sub' => 'welstand@example.org'], 'task-9', ['conclusion' => 'misschien'], 422],
			[['sub' => 'welstand@example.org'], 'task-9', [], 422],
		];
		foreach ($cases as [$claims, $taskId, $payload, $status]) {
			$portal = self::portal(task: self::openTask());
			$result = $this->service(portal: $portal)->complete(claims: $claims, request: ['taskId' => $taskId] + $payload);

			$this->assertSame(expected: $status, actual: $result['status']);
			$this->assertSame(expected: [], actual: $portal->shown);
		}
	}//end testIncompleteRequestsAreRefusedFirst()

	/**
	 * Without OpenRegister's portal seam the answer is unavailable.
	 *
	 * @return void
	 */
	public function testWithoutThePortalSeamItIsUnavailable(): void {
		$result = $this->service(portal: null)->complete(claims: ['sub' => 'welstand@example.org'], request: ['taskId' => 'task-9'] + self::answer());

		$this->assertSame(expected: ['status' => 503, 'body' => ['error' => 'unavailable']], actual: $result);
	}//end testWithoutThePortalSeamItIsUnavailable()

	/**
	 * An advice already given is a 409; any other refusal a 503.
	 *
	 * @return void
	 */
	public function testARefusedCompletionIsAnswered(): void {
		$conflict = $this->service(portal: self::portal(task: self::openTask(), throws: new TaskConflictException('terminal')))
			->complete(claims: ['sub' => 'welstand@example.org'], request: ['taskId' => 'task-9', 'conclusion' => 'positive']);
		$failure  = $this->service(portal: self::portal(task: self::openTask(), throws: new RuntimeException('down')))
			->complete(claims: ['sub' => 'welstand@example.org'], request: ['taskId' => 'task-9', 'conclusion' => 'positive']);

		$this->assertSame(expected: 409, actual: $conflict['status']);
		$this->assertSame(expected: ['status' => 503, 'body' => ['error' => 'unavailable']], actual: $failure);
	}//end testARefusedCompletionIsAnswered()

	/**
	 * The advice document goes to OpenRegister as the completion's upload, which stores it as the task's
	 * evidence (REQ-ADV-TASK-08).
	 *
	 * @return void
	 */
	public function testTheAdviceDocumentIsTheCompletionsUpload(): void {
		$portal   = self::portal(task: self::openTask());
		$document = ['name' => 'advies.pdf', 'type' => 'application/pdf', 'size' => 2048, 'tmp_name' => '/tmp/php-advies'];
		$result   = $this->service(portal: $portal)->complete(claims: ['sub' => 'welstand@example.org'], request: ['taskId' => 'task-9', 'conclusion' => 'positive', 'files' => [$document]]);

		$this->assertSame(expected: 200, actual: $result['status']);
		$this->assertSame(expected: [$document], actual: $portal->completed[0]['completion']->files);
	}//end testTheAdviceDocumentIsTheCompletionsUpload()

	/**
	 * Two documents, or one over 10 MB, are refused before the task is read.
	 *
	 * @return void
	 */
	public function testTooManyOrTooLargeDocumentsAreRefused(): void {
		$pdf = ['name' => 'a.pdf', 'type' => 'application/pdf', 'size' => 10, 'tmp_name' => '/tmp/a'];
		foreach ([[$pdf, $pdf], [['size' => 10485761] + $pdf]] as $files) {
			$portal = self::portal(task: self::openTask());
			$result = $this->service(portal: $portal)->complete(claims: ['sub' => 'welstand@example.org'], request: ['taskId' => 'task-9', 'conclusion' => 'positive', 'files' => $files]);

			$this->assertSame(expected: 422, actual: $result['status']);
			$this->assertSame(expected: [], actual: $portal->shown);
		}
	}//end testTooManyOrTooLargeDocumentsAreRefused()

	/**
	 * A document OpenRegister refuses under the task's upload rules, a file that is no PDF, answers 422 with its reason.
	 *
	 * @return void
	 */
	public function testADocumentOpenRegisterRefusesIsInvalid(): void {
		$refusal = new TaskValidationException("File 'foto.jpg' has type 'image/jpeg', which is not one of application/pdf (uploadAcceptedTypes).");
		$result  = $this->service(portal: self::portal(task: self::openTask(), throws: $refusal))
			->complete(claims: ['sub' => 'welstand@example.org'], request: ['taskId' => 'task-9', 'conclusion' => 'positive']);

		$this->assertSame(expected: ['status' => 422, 'body' => ['error' => 'invalid', 'message' => $refusal->getMessage()]], actual: $result);
	}//end testADocumentOpenRegisterRefusesIsInvalid()

	/**
	 * The service on a portal seam.
	 *
	 * @param object|null $portal The seam getOpenRegisterClass answers.
	 *
	 * @return ExternalAdviceCompletion
	 */
	private function service(?object $portal): ExternalAdviceCompletion {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getOpenRegisterClass')->willReturn($portal);

		return new ExternalAdviceCompletion(settingsService: $settings, logger: $this->createMock(originalClassName: LoggerInterface::class));
	}//end service()

	/**
	 * A positive answer.
	 *
	 * @return array<string, string>
	 */
	private static function answer(): array {
		return ['conclusion' => 'positive'];
	}//end answer()

	/**
	 * An open external advice task for the Welstandscommissie's portal account.
	 *
	 * @return array<string, mixed> The serialised task.
	 */
	private static function openTask(): array {
		return [
			'uuid' => 'task-9',
			'kind' => 'advice',
			'performerType' => 'external',
			'assignee' => 'party:welstand@example.org',
			'state' => 'available',
		];
	}//end openTask()

	/**
	 * A task object as the seam answers it.
	 *
	 * @param array<string, mixed> $row The serialised task.
	 *
	 * @return \JsonSerializable The task.
	 */
	public static function serialised(array $row): \JsonSerializable {
		return new class($row) implements \JsonSerializable {
			/**
			 * Hold the row.
			 *
			 * @param array<string, mixed> $row The row.
			 */
			public function __construct(private readonly array $row) {
			}

			/**
			 * The row.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return $this->row;
			}
		};
	}//end serialised()

	/**
	 * A portal seam recording show and complete.
	 *
	 * @param array<string, mixed>|null $task   The task show answers; null throws.
	 * @param \Throwable|null           $throws What complete throws, if anything.
	 *
	 * @return object The seam.
	 */
	private static function portal(?array $task, ?\Throwable $throws = null): object {
		return new class($task, $throws) {
			/**
			 * The subjects shown a task.
			 *
			 * @var array<int, PortalSubject>
			 */
			public array $shown = [];

			/**
			 * The completions.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $completed = [];

			/**
			 * Hold the task.
			 *
			 * @param array<string, mixed>|null $task   The task.
			 * @param \Throwable|null           $throws What complete throws.
			 */
			public function __construct(private readonly ?array $task, private readonly ?\Throwable $throws) {
			}

			/**
			 * Show the task to a subject.
			 *
			 * @param PortalSubject $subject The subject.
			 * @param string        $uuid    The task.
			 *
			 * @return object The task.
			 */
			public function show(PortalSubject $subject, string $uuid): object {
				$this->shown[] = $subject;
				if ($this->task === null) {
					throw new RuntimeException('No such portal task: ' . $uuid);
				}

				return ExternalAdviceCompletionTest::serialised(row: $this->task);
			}

			/**
			 * Complete the task.
			 *
			 * @param PortalSubject    $subject    The subject.
			 * @param string           $uuid       The task.
			 * @param PortalCompletion $completion The completion.
			 * @param string           $viaApp     The completing app.
			 *
			 * @return object The completed task.
			 */
			public function complete(PortalSubject $subject, string $uuid, PortalCompletion $completion, string $viaApp = ''): object {
				if ($this->throws !== null) {
					throw $this->throws;
				}

				$this->completed[] = compact('subject', 'uuid', 'completion', 'viaApp');
				return ExternalAdviceCompletionTest::serialised(row: ['uuid' => $uuid]);
			}
		};
	}//end portal()
}//end class
