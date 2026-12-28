<?php

/**
 * Dossiq FormSubmittedListener test.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\FormSubmittedListener;
use OCA\Dossiq\Service\FormsIntakeService;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A Forms submission opens a case for its form, with its answers read by the
 * submission id the event names, keyed by question text.
 */
#[CoversClass(\OCA\Dossiq\Listener\FormSubmittedListener::class)]
class FormSubmittedListenerTest extends TestCase {

	/**
	 * The answers of the named submission are keyed by question text, falling
	 * back to the question id; a repeated question gives a list.
	 *
	 * @return void
	 */
	public function testTheAnswersOfTheNamedSubmissionAreKeyedByQuestion(): void {
		$answers = [
			self::entity(columns: ['questionId' => 1, 'text' => 'Ada']),
			self::entity(columns: ['questionId' => 2, 'text' => 'a']),
			self::entity(columns: ['questionId' => 2, 'text' => 'b']),
			self::entity(columns: ['questionId' => 9, 'text' => 'gone']),
		];
		$texts = [1 => 'Name', 2 => 'Choices'];

		$intake = $this->createMock(originalClassName: FormsIntakeService::class);
		$intake->expects($this->once())->method('caseFor')->with(
			'abc123',
			['Name' => 'Ada', 'Choices' => ['a', 'b'], '9' => 'gone']
		);

		$this->listener(intake: $intake, container: $this->container(answers: $answers, texts: $texts, expect: 42))
			->handle(self::event(form: ['hash' => ' abc123 '], submissionId: 42));
	}//end testTheAnswersOfTheNamedSubmissionAreKeyedByQuestion()

	/**
	 * Without the Forms mappers the case still opens, with no answers.
	 *
	 * @return void
	 */
	public function testFormsAbsentOpensTheCaseWithoutAnswers(): void {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('has')->willReturn(false);
		$container->expects($this->never())->method('get');

		$intake = $this->createMock(originalClassName: FormsIntakeService::class);
		$intake->expects($this->once())->method('caseFor')->with('h-1', []);

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		(new FormSubmittedListener(intake: $intake, container: $container, logger: $logger))
			->handle(self::event(form: self::entity(columns: ['hash' => 'h-1']), submissionId: 1));
	}//end testFormsAbsentOpensTheCaseWithoutAnswers()

	/**
	 * A submission that cannot be read opens the case with no answers.
	 *
	 * @return void
	 */
	public function testASubmissionNotFoundGivesNoAnswers(): void {
		$container = $this->container(answers: new \RuntimeException('Did expect one result but found none'), texts: [], expect: 7);

		$intake = $this->createMock(originalClassName: FormsIntakeService::class);
		$intake->expects($this->once())->method('caseFor')->with('h-2', []);

		$this->listener(intake: $intake, container: $container)
			->handle(self::event(form: ['hash' => 'h-2'], submissionId: 7));
	}//end testASubmissionNotFoundGivesNoAnswers()

	/**
	 * An event that names no submission reads nothing.
	 *
	 * @return void
	 */
	public function testNoSubmissionIdReadsNothing(): void {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->expects($this->never())->method('get');

		$intake = $this->createMock(originalClassName: FormsIntakeService::class);
		$intake->expects($this->once())->method('caseFor')->with('h-3', []);

		$this->listener(intake: $intake, container: $container)
			->handle(self::event(form: ['hash' => 'h-3'], submissionId: null));
	}//end testNoSubmissionIdReadsNothing()

	/**
	 * Events that open nothing.
	 *
	 * @return array<string, array{0: Event}>
	 */
	public static function nothing(): array {
		return [
			'no form' => [self::event(form: null, submissionId: 1)],
			'an empty hash' => [self::event(form: ['hash' => '  '], submissionId: 1)],
			'a form without a hash' => [self::event(form: new \stdClass(), submissionId: 1)],
			'not a forms event' => [new Event()],
		];
	}//end nothing()

	/**
	 * Without a hash there is no form to look up, so no case is opened.
	 *
	 * @param Event $event The event.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('nothing')]
	public function testNoHashOpensNothing(Event $event): void {
		$intake = $this->createMock(originalClassName: FormsIntakeService::class);
		$intake->expects($this->never())->method('caseFor');

		$this->listener(intake: $intake)->handle($event);
	}//end testNoHashOpensNothing()

	/**
	 * Build the listener.
	 *
	 * @param FormsIntakeService       $intake    The intake.
	 * @param ContainerInterface|null  $container The container, or one without Forms.
	 *
	 * @return FormSubmittedListener
	 */
	private function listener(FormsIntakeService $intake, ?ContainerInterface $container = null): FormSubmittedListener {
		return new FormSubmittedListener(
			intake: $intake,
			container: ($container ?? $this->createMock(originalClassName: ContainerInterface::class)),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end listener()

	/**
	 * A container serving Forms-shaped mappers: AnswerMapper::findBySubmission(int)
	 * and QuestionMapper::findById(int|float) returning an Entity with getText().
	 *
	 * @param array|\Throwable $answers The answers, or what findBySubmission throws.
	 * @param array<int,string> $texts   Question id to question text.
	 * @param int               $expect  The only submission id that may be asked for.
	 *
	 * @return ContainerInterface
	 */
	private function container(array|\Throwable $answers, array $texts, int $expect): ContainerInterface {
		$answerMapper = new class ($answers, $expect) {
			/**
			 * Constructor.
			 *
			 * @param array|\Throwable $answers The answers.
			 * @param int               $expect  The expected id.
			 */
			public function __construct(private readonly array|\Throwable $answers, private readonly int $expect) {
			}

			/**
			 * Forms' AnswerMapper::findBySubmission.
			 *
			 * @param int $submissionId The submission.
			 *
			 * @return array
			 */
			public function findBySubmission(int $submissionId): array {
				if ($submissionId !== $this->expect) {
					throw new \LogicException('asked for another submission');
				}

				if ($this->answers instanceof \Throwable) {
					throw $this->answers;
				}

				return $this->answers;
			}
		};
		$questionMapper = new class ($texts) {
			/**
			 * Constructor.
			 *
			 * @param array<int,string> $texts The texts.
			 */
			public function __construct(private readonly array $texts) {
			}

			/**
			 * Forms' QuestionMapper::findById, which throws for an unknown question.
			 *
			 * @param int|float $questionId The question.
			 *
			 * @return object
			 */
			public function findById(int|float $questionId): object {
				if (isset($this->texts[(int)$questionId]) === false) {
					throw new \RuntimeException('no such question');
				}

				return FormSubmittedListenerTest::entity(columns: ['text' => $this->texts[(int)$questionId]]);
			}
		};

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('has')->willReturn(true);
		$container->method('get')->willReturnMap(
			[
				[FormSubmittedListener::ANSWER_MAPPER, $answerMapper],
				[FormSubmittedListener::QUESTION_MAPPER, $questionMapper],
			]
		);
		return $container;
	}//end container()

	/**
	 * An object shaped like a Nextcloud Entity: protected columns, getters via __call.
	 *
	 * @param array<string, mixed> $columns The column values.
	 *
	 * @return object The entity.
	 */
	public static function entity(array $columns): object {
		return new class ($columns) {
			/**
			 * Constructor.
			 *
			 * @param array<string, mixed> $columns The columns.
			 */
			public function __construct(protected array $columns) {
			}

			/**
			 * Serve getX() for a column and throw for anything else, as Entity::__call does.
			 *
			 * @param string            $name      The method.
			 * @param array<int, mixed> $arguments The arguments.
			 *
			 * @return mixed
			 */
			public function __call(string $name, array $arguments): mixed {
				$column = lcfirst(substr($name, 3));
				if (str_starts_with($name, 'get') === true && array_key_exists($column, $this->columns) === true) {
					return $this->columns[$column];
				}

				throw new \BadFunctionCallException($column . ' is not a valid attribute');
			}
		};
	}//end entity()

	/**
	 * The event Forms fires: getForm() and getWebhookSerializable() only, as the
	 * real FormSubmittedEvent (its submission is private and has no answers).
	 *
	 * @param mixed    $form         The form.
	 * @param int|null $submissionId The submission id in the payload.
	 *
	 * @return Event
	 */
	private static function event(mixed $form, ?int $submissionId): Event {
		return new class ($form, $submissionId) extends Event {
			/**
			 * Constructor.
			 *
			 * @param mixed    $form         The form.
			 * @param int|null $submissionId The submission id.
			 */
			public function __construct(private readonly mixed $form, private readonly ?int $submissionId) {
				parent::__construct();
			}

			/**
			 * The form.
			 *
			 * @return mixed
			 */
			public function getForm(): mixed {
				return $this->form;
			}

			/**
			 * The webhook payload, as Submission::read() shapes it.
			 *
			 * @return array
			 */
			public function getWebhookSerializable(): array {
				$submission = [];
				if ($this->submissionId !== null) {
					$submission = ['id' => $this->submissionId, 'formId' => 1, 'userId' => 'u', 'timestamp' => 1];
				}

				return [
					'form' => [],
					'submission' => $submission,
				];
			}
		};
	}//end event()
}//end class
