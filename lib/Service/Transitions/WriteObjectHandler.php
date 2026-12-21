<?php

/**
 * Action `writeObject`: writes an object in a register through OpenRegister's object-write node.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Transitions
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
 * @spec openspec/specs/automatic-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Transitions;

use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowNodeInvoker;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use Override;

/**
 * Runs `openregister.object-write` on the case, with the case's answers addressable by name.
 *
 * The action's config IS the object-write config (register, schema, operation,
 * match, fields, ...). A case keeps its answers as a `properties` list of
 * `{name, value}` entries, which a dotted `{{path}}` cannot address by name, so
 * the node gets the case plus `answers`: that list as a map from name to value.
 *
 * @spec openspec/specs/automatic-actions/spec.md
 */
class WriteObjectHandler implements ActionHandlerInterface {

	/**
	 * The node that does the write.
	 *
	 * @var string
	 */
	public const NODE = 'openregister.object-write';

	/**
	 * The key the answers map is handed to the node under.
	 *
	 * @var string
	 */
	public const ANSWERS_KEY = 'answers';

	/**
	 * OpenRegister's node catalogue, resolved by name.
	 *
	 * @var string
	 */
	private const NODE_REGISTRY = 'OCA\\OpenRegister\\Service\\Flow\\FlowNodeRegistry';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves OpenRegister's node catalogue, which may be absent.
	 * @param LoggerInterface    $logger    Logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Write the configured object for the case.
	 *
	 * @param array<string, mixed> $actionConfig      The object-write config, with `type`.
	 * @param array<string, mixed> $case              The case the action runs on.
	 * @param array<string, mixed> $transitionContext The transition context; `userId` is who acts.
	 *
	 * @return ActionResult The result.
	 *
	 * @spec openspec/specs/automatic-actions/spec.md
	 */
	#[Override]
	public function handle(array $actionConfig, array $case, array $transitionContext): ActionResult {
		try {
			$registry = $this->registry();
		} catch (Throwable $e) {
			return $this->needsOpenRegister(failure: $e);
		}

		$config = $actionConfig;
		unset($config['type']);

		try {
			$items = self::written(node: $registry->get(type: self::NODE), config: $config, case: $case, transitionContext: $transitionContext);
		} catch (Throwable $e) {
			return $this->notWritten(case: $case, failure: $e);
		}

		return new ActionResult(succeeded: true, data: ['written' => count($items)]);
	}//end handle()

	/**
	 * Log that OpenRegister's node catalogue is unavailable and answer that the write needs it.
	 *
	 * @param Throwable $failure Why the catalogue could not be had.
	 *
	 * @return ActionResult
	 */
	private function needsOpenRegister(Throwable $failure): ActionResult {
		$this->logger->warning('WriteObjectHandler: OpenRegister node catalogue unavailable', ['error' => $failure->getMessage()]);
		return new ActionResult(succeeded: false, error: 'write_object_needs_openregister');
	}//end needsOpenRegister()

	/**
	 * Run the write-object node on the case, with its answers.
	 *
	 * @param IFlowNode            $node              The write-object node.
	 * @param array<string, mixed> $config            The action config without its type.
	 * @param array<string, mixed> $case              The case.
	 * @param array<string, mixed> $transitionContext Transition context.
	 *
	 * @return array<int|string, mixed> The node's output items.
	 */
	private static function written(IFlowNode $node, array $config, array $case, array $transitionContext): array {
		return (new FlowNodeInvoker())->execute(
			node: $node,
			call: new FlowNodeCall(
				items: [['json' => self::withAnswers(case: $case)]],
				config: $config,
				context: self::runContext(context: $transitionContext)
			)
		);
	}//end written()

	/**
	 * Log an object that was not written and answer the node's reason, or `write_object_failed` when it gave none.
	 *
	 * @param array<string, mixed> $case    The case.
	 * @param Throwable            $failure What the node threw.
	 *
	 * @return ActionResult
	 */
	private function notWritten(array $case, Throwable $failure): ActionResult {
		$this->logger->warning(
			'WriteObjectHandler: the object was not written',
			['case' => (string)($case['id'] ?? ''), 'error' => $failure->getMessage()]
		);
		$message = $failure->getMessage();
		if ($message === '') {
			$message = 'write_object_failed';
		}

		return new ActionResult(succeeded: false, error: $message);
	}//end notWritten()

	/**
	 * The case with its answers as a map from name to value under `answers`.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return array<string, mixed> The case with `answers`.
	 *
	 * @spec openspec/specs/automatic-actions/spec.md
	 */
	public static function withAnswers(array $case): array {
		$answers = [];
		foreach ((array)($case['properties'] ?? []) as $answer) {
			if (is_array($answer) === false) {
				continue;
			}

			$name = trim((string)($answer['name'] ?? ''));
			if ($name !== '') {
				$answers[$name] = self::answerValue(value: ($answer['value'] ?? null));
			}
		}

		$case[self::ANSWERS_KEY] = $answers;

		return $case;
	}//end withAnswers()

	/**
	 * One stored answer as the value it holds.
	 *
	 * A multi-value field (a list of trade names, a multi-select of codes)
	 * stores its answer as JSON text: the case's answer entries are text, and
	 * the edit form reads that text back for the field. Read here it is the
	 * list or map again, so `{{answers.<name>}}` resolves to the list. Any
	 * other text, including text that is not JSON, stays as it is.
	 *
	 * @param mixed $value The stored answer.
	 *
	 * @return mixed The answer: a list or map for JSON list or map text.
	 *
	 * @spec openspec/specs/automatic-actions/spec.md
	 */
	public static function answerValue(mixed $value): mixed {
		if (is_string($value) === false) {
			return $value;
		}

		$text = trim($value);
		if ($text === '' || ($text[0] !== '[' && $text[0] !== '{')) {
			return $value;
		}

		$decoded = json_decode($text, true);
		if (is_array($decoded) === false) {
			return $value;
		}

		return $decoded;
	}//end answerValue()

	/**
	 * The run context: the acting user fills an empty run-as and triggered-by.
	 *
	 * @param array<string, mixed> $context The transition context.
	 *
	 * @return array<string, mixed> The run context.
	 *
	 * @spec openspec/specs/automatic-actions/spec.md
	 */
	public static function runContext(array $context): array {
		$actor = trim((string)($context['userId'] ?? ''));
		foreach (['runAs', 'triggeredBy'] as $key) {
			if (trim((string)($context[$key] ?? '')) === '' && $actor !== '') {
				$context[$key] = $actor;
			}
		}

		return $context;
	}//end runContext()

	/**
	 * OpenRegister's node catalogue.
	 *
	 * Resolved by name: Dossiq has no hard dependency on OpenRegister.
	 *
	 * @return FlowNodeRegistry The catalogue.
	 *
	 * @throws RuntimeException When OpenRegister or its catalogue is absent.
	 */
	private function registry(): FlowNodeRegistry {
		if (class_exists(self::NODE_REGISTRY) === false) {
			throw new RuntimeException('OpenRegister is not installed');
		}

		$registry = $this->container->get(self::NODE_REGISTRY);
		if (($registry instanceof FlowNodeRegistry) === false) {
			throw new RuntimeException('OpenRegister\'s node catalogue did not resolve');
		}

		return $registry;
	}//end registry()
}//end class
