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
 * @spec openspec/changes/transition-writes-an-object/specs/automatic-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Transitions;

use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowNodeInvoker;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Runs `openregister.object-write` on the case, with the case's answers addressable by name.
 *
 * The action's config IS the object-write config (register, schema, operation,
 * match, fields, ...). A case keeps its answers as a `properties` list of
 * `{name, value}` entries, which a dotted `{{path}}` cannot address by name, so
 * the node gets the case plus `answers`: that list as a map from name to value.
 *
 * @spec openspec/changes/transition-writes-an-object/specs/automatic-actions/spec.md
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
	 * @spec openspec/changes/transition-writes-an-object/specs/automatic-actions/spec.md
	 */
	public function handle(array $actionConfig, array $case, array $transitionContext): ActionResult {
		try {
			$registry = $this->registry();
		} catch (Throwable $e) {
			$this->logger->warning('WriteObjectHandler: OpenRegister node catalogue unavailable', ['error' => $e->getMessage()]);
			return new ActionResult(succeeded: false, error: 'write_object_needs_openregister');
		}

		$config = $actionConfig;
		unset($config['type']);

		try {
			$items = (new FlowNodeInvoker())->execute(
				node: $registry->get(type: self::NODE),
				call: new FlowNodeCall(
					items: [['json' => self::withAnswers(case: $case)]],
					config: $config,
					context: self::runContext(context: $transitionContext)
				)
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'WriteObjectHandler: the object was not written',
				['case' => (string)($case['id'] ?? ''), 'error' => $e->getMessage()]
			);
			$message = $e->getMessage();
			if ($message === '') {
				$message = 'write_object_failed';
			}

			return new ActionResult(succeeded: false, error: $message);
		}//end try

		return new ActionResult(succeeded: true, data: ['written' => count($items)]);
	}//end handle()

	/**
	 * The case with its answers as a map from name to value under `answers`.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return array<string, mixed> The case with `answers`.
	 *
	 * @spec openspec/changes/transition-writes-an-object/specs/automatic-actions/spec.md
	 */
	public static function withAnswers(array $case): array {
		$answers = [];
		foreach ((array)($case['properties'] ?? []) as $answer) {
			if (is_array($answer) === false) {
				continue;
			}

			$name = trim((string)($answer['name'] ?? ''));
			if ($name !== '') {
				$answers[$name] = ($answer['value'] ?? null);
			}
		}

		$case[self::ANSWERS_KEY] = $answers;

		return $case;
	}//end withAnswers()

	/**
	 * The run context: the acting user fills an empty run-as and triggered-by.
	 *
	 * @param array<string, mixed> $context The transition context.
	 *
	 * @return array<string, mixed> The run context.
	 *
	 * @spec openspec/changes/transition-writes-an-object/specs/automatic-actions/spec.md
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
