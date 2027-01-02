<?php

/**
 * A submitted Nextcloud Forms form, offered to the case-type binding.
 *
 * 🔴 IT NAMES NO FORMS CLASS AND TYPE HINTS NOTHING FROM `OCA\Forms`. The
 * `forms` app is optional. A type hint on a class the instance does not have
 * is a fatal when the container builds the listener, not a feature that is
 * quietly missing, so the event is taken as the framework's own `Event` and
 * read with duck typing. The registration is guarded on `class_exists`, and a
 * `::class` string does not autoload, so an instance without Forms boots
 * exactly as it does today and this listener is never constructed.
 *
 * 🔴 THE EVENT CLASS NAME IS THE ONE THING NOT VERIFIED IN THIS LANE. No
 * Forms app is installed in this checkout, so {@see EVENT} is written from the
 * app's published API and confirmed on a live instance, not here. It is a
 * single constant on purpose: if the name is wrong, `class_exists` answers
 * false, nothing registers, no submission opens a case, and the correction is
 * one line rather than a rewrite. It fails towards doing nothing, which for an
 * intake path that creates work is the right direction.
 *
 * 🔴 IT NEVER DECIDES WHETHER A CASE IS OPENED. That is
 * {@see FormsIntakeService}, which answers null for a form no case type bound.
 * This class reads a form hash, a date and the answers off whatever shape the
 * event carries, and hands them over.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/leaf-integrations/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\FormsIntakeServiceInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Hands a Forms submission to the case-type binding.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/leaf-integrations/spec.md
 */
class FormSubmittedListener implements IEventListener {

	/**
	 * The Forms event this listener is registered for.
	 *
	 * A plain string, never imported: see the class docblock.
	 *
	 * @var string
	 */
	public const EVENT = 'OCA\\Forms\\Events\\FormSubmittedEvent';

	/**
	 * The Forms mapper that lists the answers of one submission.
	 *
	 * @var string
	 */
	public const ANSWER_MAPPER = 'OCA\\Forms\\Db\\AnswerMapper';

	/**
	 * The Forms mapper that reads one question.
	 *
	 * @var string
	 */
	public const QUESTION_MAPPER = 'OCA\\Forms\\Db\\QuestionMapper';

	/**
	 * Constructor.
	 *
	 * @param FormsIntakeServiceInterface $intake    Decides whether a submission opens a case.
	 * @param ContainerInterface          $container Resolves the Forms mappers when Forms is enabled.
	 * @param LoggerInterface             $logger    Logger.
	 */
	public function __construct(
		private readonly FormsIntakeServiceInterface $intake,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Offer one submission to the binding.
	 *
	 * @param Event $event The Forms submission event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leaf-integrations/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		$form = $this->call(subject: $event, method: 'getForm');
		$hash = trim((string)$this->read(subject: $form, key: 'hash'));
		if ($hash === '') {
			return;
		}

		$this->intake->caseFor(
			formHash: $hash,
			answers: $this->answers(event: $event),
		);
	}//end handle()

	/**
	 * The answers, question text to value.
	 *
	 * Forms' event carries no submission object. Its webhook payload names the
	 * submission by id (and holds no answers), so the answers are read from
	 * Forms' own mapper for that one id and nothing else. No Forms mapper, no
	 * submission id or a failed read all answer no answers, and are logged.
	 *
	 * @param Event $event The Forms submission event.
	 *
	 * @return array<string, mixed> The answers.
	 */
	private function answers(Event $event): array {
		$id = $this->submissionId(event: $event);
		if ($this->isSubmissionId(id: $id) === false) {
			$this->logger->warning('FormSubmittedListener: the Forms event names no submission, so no answers were read');
			return [];
		}

		if ($this->container->has(self::ANSWER_MAPPER) === false || $this->container->has(self::QUESTION_MAPPER) === false) {
			$this->logger->warning('FormSubmittedListener: the Forms mappers are not available, so no answers were read');
			return [];
		}

		try {
			$answers   = $this->container->get(self::ANSWER_MAPPER)->findBySubmission((int)$id);
			$questions = $this->container->get(self::QUESTION_MAPPER);
			return $this->keyed(answers: $answers, questions: $questions);
		} catch (Throwable $e) {
			$this->logger->warning(
				'FormSubmittedListener: could not read the answers of submission {id}: {message}',
				['id' => $id, 'message' => $e->getMessage(), 'exception' => $e]
			);
			return [];
		}
	}//end answers()

	/**
	 * The submission id the Forms webhook payload names, or null.
	 *
	 * @param Event $event The Forms submission event.
	 *
	 * @return mixed The id as Forms sent it.
	 */
	private function submissionId(Event $event): mixed {
		$payload = $this->call(subject: $event, method: 'getWebhookSerializable');
		if (is_array($payload) === false || is_array($payload['submission'] ?? null) === false) {
			return null;
		}

		return ($payload['submission']['id'] ?? null);
	}//end submissionId()

	/**
	 * Whether a value is a usable submission id: an int, or a string of digits.
	 *
	 * @param mixed $id The value.
	 *
	 * @return bool
	 */
	private function isSubmissionId(mixed $id): bool {
		return is_int($id) === true || (is_string($id) === true && ctype_digit($id) === true);
	}//end isSubmissionId()

	/**
	 * The text of a question, or its id when the question is gone or has no text.
	 *
	 * @param object $questions  The Forms question mapper.
	 * @param mixed  $questionId The question id.
	 *
	 * @return string
	 */
	private function questionText(object $questions, mixed $questionId): string {
		try {
			$question = trim((string)$this->read(subject: $questions->findById($questionId), key: 'text'));
		} catch (Throwable $e) {
			// A deleted question still has its id.
			$question = '';
		}

		if ($question === '') {
			return trim((string)$questionId);
		}

		return $question;
	}//end questionText()

	/**
	 * Key the answers by question text, falling back to the question id.
	 *
	 * A question answered more than once (multiple choice) gives a list.
	 *
	 * @param mixed  $answers   The answers of the submission.
	 * @param object $questions The Forms question mapper.
	 *
	 * @return array<string, mixed> The answers.
	 */
	private function keyed(mixed $answers, object $questions): array {
		$rows = [];
		if (is_array($answers) === false) {
			return $rows;
		}

		foreach ($answers as $answer) {
			$entry = $this->answerEntry(answer: $answer, questions: $questions);
			if ($entry === null) {
				continue;
			}

			[$question, $value] = $entry;
			if (array_key_exists($question, $rows) === false) {
				$rows[$question] = $value;
				continue;
			}

			$rows[$question] = [...(array)$rows[$question], $value];
		}

		return $rows;
	}//end keyed()

	/**
	 * One answer as its question text and value, or null when it names no question.
	 *
	 * @param mixed  $answer    One answer of the submission.
	 * @param object $questions The Forms question mapper.
	 *
	 * @return array{0: string, 1: mixed}|null The question text and the answer's text.
	 */
	private function answerEntry(mixed $answer, object $questions): ?array {
		$questionId = $this->read(subject: $answer, key: 'questionId');
		if ($questionId === null || $questionId === '') {
			return null;
		}

		return [
			$this->questionText(questions: $questions, questionId: $questionId),
			$this->read(subject: $answer, key: 'text'),
		];
	}//end answerEntry()

	/**
	 * Call a method on the event's payload, when it has one.
	 *
	 * @param mixed  $subject The object to ask.
	 * @param string $method  The method name.
	 *
	 * @return mixed The answer, or null.
	 */
	private function call(mixed $subject, string $method): mixed {
		if (is_object($subject) === false || method_exists($subject, $method) === false) {
			return null;
		}

		return $subject->$method();
	}//end call()

	/**
	 * Read one field off an entity, array or getter.
	 *
	 * Forms' entities are Nextcloud `Entity` objects, so a field is reachable
	 * as a property and as `getField()`. Both are tried, and an array is
	 * accepted too, because an event that hands over plain rows is the shape
	 * a test uses.
	 *
	 * @param mixed  $subject The thing to read.
	 * @param string $key     The field name.
	 *
	 * @return mixed The value, or null.
	 */
	private function read(mixed $subject, string $key): mixed {
		if (is_array($subject) === true) {
			return ($subject[$key] ?? null);
		}

		if (is_object($subject) === false) {
			return null;
		}

		// Forms' entities serve their getters through Entity::__call, so
		// method_exists() is false for them, and their columns are PROTECTED,
		// so reading the property from here threw. Ask whether the getter can
		// be called; Entity::__call throws for a column the entity lacks.
		$getter = 'get' . ucfirst($key);
		if (is_callable([$subject, $getter]) === true) {
			try {
				return $subject->$getter();
			} catch (\BadFunctionCallException $e) {
				return null;
			}
		}

		return (get_object_vars($subject)[$key] ?? null);
	}//end read()
}//end class
