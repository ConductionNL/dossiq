<?php

/**
 * Turns the configuration of a retired dossiq step into the steps that replace it.
 *
 * Dossiq's own mail, notification, field, decision, document and webhook
 * steps are gone because their owners now provide them. A stored flow still names the
 * old type with the old configuration keys, so renaming the type is not
 * enough: the keys, the template syntax and sometimes the number of steps
 * differ. This class holds one translation per retired type.
 *
 * WHAT IT RETURNS is a list of steps (type + config) that together do what
 * the one retired step did. Most translations are one step. Two are two:
 * writing a field and evaluating a decision table both changed the STORED
 * case, and OpenRegister splits "compute onto the item" from "write the
 * object", so the translation is a compute step followed by an object write.
 *
 * WHAT IT REFUSES it refuses by throwing {@see UnmappableStep} with a reason,
 * never by producing a step that would do something else. The caller logs
 * the reason and leaves the step in place.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/flow-nodes-to-their-owners/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Flow;

use OCA\Dossiq\Service\Dmn\StoredDecisionTables;
use OCA\Dossiq\Service\SettingsService;
use OCP\IL10N;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * One translation per retired step type.
 *
 * @spec openspec/specs/flow-nodes-to-their-owners/spec.md
 */
class RetiredNodeTranslator {

	/**
	 * OpenRegister's send-email step.
	 *
	 * @var string
	 */
	public const SEND_EMAIL = 'openregister.send-email';

	/**
	 * OpenRegister's send-notification step.
	 *
	 * @var string
	 */
	public const SEND_NOTIFICATION = 'openregister.send-notification';

	/**
	 * OpenRegister's object-write step.
	 *
	 * @var string
	 */
	public const OBJECT_WRITE = 'openregister.object-write';

	/**
	 * OpenRegister's set-fields step.
	 *
	 * @var string
	 */
	public const SET_FIELDS = 'openregister.set-fields';

	/**
	 * OpenRegister's decision-table step.
	 *
	 * @var string
	 */
	public const DECISION_TABLE = 'openregister.decision-table';

	/**
	 * The mode of the send-email step's external-recipient allowlist that
	 * mails an address only when the item itself holds it.
	 *
	 * @var string
	 */
	public const EXTERNAL_OBJECT = 'object';

	/**
	 * The value dossiq's setField replaced with the current time.
	 *
	 * @var string
	 */
	public const NOW_MACRO = '__now__';

	/**
	 * Where the retired steps put their result on the item, and where the
	 * object write now puts its own.
	 *
	 * @var string
	 */
	private const DEFAULT_OUTPUT = 'actionResult';

	/**
	 * Constructor.
	 *
	 * @param SettingsService       $settingsService The configured register and case schema.
	 * @param ContainerInterface    $container       Resolves the decision-table store, which needs OpenRegister.
	 * @param IL10N                 $l10n            Wording for a notification the old step left to dossiq's notifier.
	 * @param RetiredTemplateSyntax $syntax          Template rewrites.
	 * @param RetiredDocumentSteps  $documents       The document translations.
	 * @param RetiredWebhookSteps   $webhooks        The webhook translations.
	 * @param RetiredAskSteps|null  $asks            The askPerson translation; absent, an ask is left in place.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly ContainerInterface $container,
		private readonly IL10N $l10n,
		private readonly RetiredTemplateSyntax $syntax,
		private readonly RetiredDocumentSteps $documents,
		private readonly RetiredWebhookSteps $webhooks,
		private readonly ?RetiredAskSteps $asks = null,
	) {
	}//end __construct()

	/**
	 * Translate one retired step's configuration.
	 *
	 * @param string               $translation The row's translation key.
	 * @param array<string, mixed> $config      The retired step's configuration.
	 *
	 * @return array<int, array{type: string, config: array<string, mixed>}> The replacing steps, in order.
	 *
	 * @throws UnmappableStep When the configuration has no faithful equivalent.
	 *
	 * @spec openspec/specs/flow-nodes-to-their-owners/spec.md
	 * @spec openspec/specs/webhook-steps-through-integriq/spec.md
	 */
	public function translate(string $translation, array $config): array {
		return match ($translation) {
			RetiredNodeMap::EMAIL_ACTION => [$this->emailFromAction(config: $config)],
			RetiredNodeMap::EMAIL_TRANSITION => [$this->emailFromTransition(config: $config)],
			RetiredNodeMap::NOTIFY_ROLE => [$this->notifyRole(config: $config)],
			RetiredNodeMap::NOTIFY_TRANSITION => [$this->notifyTransition(config: $config)],
			RetiredNodeMap::SET_FIELD => $this->setField(config: $config),
			RetiredNodeMap::DECISION => $this->decision(config: $config),
			RetiredNodeMap::DOCUMENT_CREATE => [$this->documents->create(config: $config)],
			RetiredNodeMap::DOCUMENT_MERGE => [$this->documents->merge(config: $config)],
			RetiredNodeMap::WEBHOOK_TRANSITION => [$this->webhooks->transition(config: $config)],
			RetiredNodeMap::WEBHOOK_ACTION => [$this->webhooks->action(config: $config)],
			RetiredNodeMap::ASK_PERSON => [$this->askStep(config: $config)],
			default => throw new UnmappableStep(message: 'no translation is known for "' . $translation . '"'),
		};
	}//end translate()

	/**
	 * The steps a retired row turns one step's configuration into.
	 *
	 * A row with a translation is translated; a row with only a replacement
	 * keeps the configuration under the new type; a row with neither is
	 * refused.
	 *
	 * @param array{replacement: string|null, reason: string, translation?: string} $row    The row.
	 * @param array<string, mixed>                                               $config The step's configuration.
	 *
	 * @return array<int, array{type: string, config: array<string, mixed>}> The replacing steps.
	 *
	 * @throws UnmappableStep When nothing replaces the step, or its configuration cannot be carried.
	 *
	 * @spec openspec/specs/flow-nodes-to-their-owners/spec.md
	 */
	public function stepsFor(array $row, array $config): array {
		if (isset($row['translation']) === true) {
			return $this->translate(translation: $row['translation'], config: $config);
		}

		if ($row['replacement'] === null) {
			throw new UnmappableStep(message: 'it is retired and nothing replaces it (' . $row['reason'] . ')');
		}

		return [['type' => $row['replacement'], 'config' => $config]];
	}//end stepsFor()

	/**
	 * `dossiq.askPerson`: the same ask on OpenRegister's user-task step.
	 *
	 * @param array<string, mixed> $config The retired configuration.
	 *
	 * @return array{type: string, config: array<string, mixed>} The user-task step.
	 *
	 * @throws UnmappableStep When no ask translator is wired, or the ask cannot be carried.
	 */
	private function askStep(array $config): array {
		if ($this->asks === null) {
			throw new UnmappableStep(message: 'no ask translator is available');
		}

		return $this->asks->userTask(config: $config);
	}//end askStep()

	/**
	 * `dossiq.action.sendEmail`: a templated mail to a role or a literal address.
	 *
	 * @param array<string, mixed> $config The retired configuration.
	 *
	 * @return array{type: string, config: array<string, mixed>} The send-email step.
	 */
	private function emailFromAction(array $config): array {
		$recipient = $this->syntax->recipientFromRef(ref: trim((string)($config['recipientRef'] ?? '')));
		$body = self::withBody(body: $this->syntax->forMessaging(template: (string)($config['bodyTemplate'] ?? ''), what: 'body'));
		$subject = $this->syntax->forMessaging(template: (string)($config['subjectTemplate'] ?? ''), what: 'subject');

		return self::sendEmail(recipient: $recipient, message: ['subject' => $subject, 'body' => $body]);
	}//end emailFromAction()

	/**
	 * `dossiq.sendEmail`: a transition's mail to one literal address.
	 *
	 * The transition sent its `subject` and `body` as written, so they are
	 * carried unchanged. A step that named a stored email template cannot be
	 * carried: the send-email step has no template reference.
	 *
	 * @param array<string, mixed> $config The retired configuration.
	 *
	 * @return array{type: string, config: array<string, mixed>} The send-email step.
	 */
	private function emailFromTransition(array $config): array {
		$template = trim((string)($config['template'] ?? ''));
		if ($template !== '') {
			throw new UnmappableStep(message: 
				'the step sends the stored email template "' . $template . '", and the send-email step has no template reference'
			);
		}

		$recipient = trim((string)($config['to'] ?? ($config['recipient'] ?? '')));
		if ($recipient === '') {
			throw new UnmappableStep(message: 'the step names no recipient');
		}

		$body = self::withBody(body: (string)($config['body'] ?? ''));

		return self::sendEmail(recipient: $recipient, message: ['subject' => (string)($config['subject'] ?? ''), 'body' => $body]);
	}//end emailFromTransition()

	/**
	 * The body of a mail; refused when it is blank, which the send-email step refuses.
	 *
	 * @param string $body The body.
	 *
	 * @return string The body.
	 *
	 * @throws UnmappableStep When the body is blank.
	 */
	private static function withBody(string $body): string {
		if (trim($body) === '') {
			throw new UnmappableStep(message: 'the step has no body, which the send-email step refuses');
		}

		return $body;
	}//end withBody()

	/**
	 * The send-email step for one recipient.
	 *
	 * @param string                $recipient The recipient.
	 * @param array<string, string> $message   The `subject` and `body`.
	 *
	 * @return array{type: string, config: array<string, mixed>} The send-email step.
	 */
	private static function sendEmail(string $recipient, array $message): array {
		return [
			'type' => self::SEND_EMAIL,
			'config' => [
				'recipients' => [$recipient],
				'externalRecipients' => self::EXTERNAL_OBJECT,
				'subject' => $message['subject'],
				'body' => $message['body'],
			],
		];
	}//end sendEmail()

	/**
	 * `dossiq.action.notifyRole`: tell everyone who holds a role on the case.
	 *
	 * The role was read from `case.<role>` and `case.<role>Members`; both
	 * become field references. dossiq's notifier worded an empty message
	 * itself, so that wording is written into the step.
	 *
	 * @param array<string, mixed> $config The retired configuration.
	 *
	 * @return array{type: string, config: array<string, mixed>} The send-notification step.
	 */
	private function notifyRole(array $config): array {
		$role = trim((string)($config['roleSlug'] ?? ''));
		if ($role === '' || preg_match('/^[a-zA-Z0-9_-]+$/', $role) !== 1) {
			throw new UnmappableStep(message: 'the step names no role field the send-notification step can read');
		}

		$message = trim($this->syntax->forMessaging(template: (string)($config['messageTemplate'] ?? ''), what: 'message'));
		if ($message === '') {
			$message = $this->l10n->t('Open the case to see what to do next.');
		}

		return [
			'type' => self::SEND_NOTIFICATION,
			'config' => [
				'recipients' => ['{{ ' . $role . ' }}', '{{ ' . $role . 'Members }}'],
				'title' => $this->l10n->t('A case you handle needs your attention'),
				'message' => $message,
			],
		];
	}//end notifyRole()

	/**
	 * `dossiq.notify`: tell one user, or the case's assignee, about a transition.
	 *
	 * @param array<string, mixed> $config The retired configuration; a transition
	 *                                     may add `transitionLabel`.
	 *
	 * @return array{type: string, config: array<string, mixed>} The send-notification step.
	 */
	private function notifyTransition(array $config): array {
		$recipient = trim((string)($config['userId'] ?? ($config['recipient'] ?? '')));
		if ($recipient === '') {
			$recipient = '{{ assignee }}';
		}

		$title = $this->l10n->t('A case you handle changed status');
		$label = trim((string)($config['transitionLabel'] ?? ''));
		if ($label !== '') {
			$title = $this->l10n->t('A case you handle changed status: %s', [$label]);
		}

		$message = trim((string)($config['message'] ?? ''));
		if ($message === '') {
			$message = $this->l10n->t('Open the case to see what changed.');
		}

		return [
			'type' => self::SEND_NOTIFICATION,
			'config' => [
				'recipients' => [$recipient],
				'title' => $title,
				'message' => $message,
			],
		];
	}//end notifyTransition()

	/**
	 * `dossiq.setField`: write one value onto the stored case.
	 *
	 * Two steps. The value goes onto the item first, so the steps after this
	 * one see it as they did, and then only that field is written to the
	 * stored case. `__now__` becomes OpenRegister's `now` expression.
	 *
	 * @param array<string, mixed> $config The retired configuration.
	 *
	 * @return array<int, array{type: string, config: array<string, mixed>}> The steps.
	 */
	private function setField(array $config): array {
		$field = self::writableField(config: $config);

		return [
			['type' => self::SET_FIELDS, 'config' => self::computeOf(field: $field, value: ($config['value'] ?? null))],
			$this->caseWrite(fields: [$field], output: (string)($config['output'] ?? '')),
		];
	}//end setField()

	/**
	 * The field a retired setField step writes, when it is one plain property name.
	 *
	 * @param array<string, mixed> $config The retired configuration.
	 *
	 * @return string The field.
	 *
	 * @throws UnmappableStep When the step names no field, or one that is not a plain property name.
	 */
	private static function writableField(array $config): string {
		$field = trim((string)($config['field'] ?? ''));
		if ($field === '' || preg_match('/^[a-zA-Z0-9_-]+$/', $field) !== 1) {
			throw new UnmappableStep(message: 'the step names no field that can be written as one property');
		}

		return $field;
	}//end writableField()

	/**
	 * The set-fields configuration for one value: `__now__` becomes OpenRegister's
	 * `now` expression, any other value is set as it is.
	 *
	 * @param string $field The field.
	 * @param mixed  $value The retired value.
	 *
	 * @return array<string, array<string, mixed>> The configuration.
	 *
	 * @throws UnmappableStep When a text value holds "{{", which OpenRegister would read as a placeholder.
	 */
	private static function computeOf(string $field, mixed $value): array {
		if ($value === self::NOW_MACRO) {
			return ['compute' => [$field => ['now' => []]]];
		}

		if (is_string($value) === true && str_contains($value, '{{') === true) {
			throw new UnmappableStep(message: 'the value holds "{{", which dossiq wrote as text and OpenRegister would read as a placeholder');
		}

		return ['set' => [$field => $value]];
	}//end computeOf()

	/**
	 * `dossiq.evaluateDecision`: decide by a stored table and write the outputs onto the case.
	 *
	 * OpenRegister's decision-table step names the stored table by `tableRef`
	 * (openregister#4572): the table lives once in the decision-tables register
	 * and an edit there reaches every flow. It is read now only to learn which
	 * outputs to write. The outputs land on the item; the object write then
	 * stores them.
	 *
	 * @param array<string, mixed> $config The retired configuration.
	 *
	 * @return array<int, array{type: string, config: array<string, mixed>}> The steps.
	 *
	 * @spec openspec/specs/decision-tables/spec.md
	 */
	private function decision(array $config): array {
		$key = trim((string)($config['decisionKey'] ?? ''));
		if ($key === '') {
			throw new UnmappableStep(message: 'the step names no decision table');
		}

		[$storedKey, $table] = $this->decisionTable(key: $key);
		$fields = $this->decisionOutputFields(table: $table, step: ['config' => $config, 'key' => $key]);

		$step = $this->decisionStep(storedKey: $storedKey, config: $config);

		return [
			['type' => self::DECISION_TABLE, 'config' => $step],
			$this->caseWrite(fields: $fields, output: (string)($config['output'] ?? '')),
		];
	}//end decision()

	/**
	 * The case fields the decision table's outputs are written to.
	 *
	 * @param array<string, mixed> $table The stored table definition.
	 * @param array<string, mixed> $step  The retired configuration (`config`) and the table's dossiq key (`key`).
	 *
	 * @return array<int, string> The fields.
	 *
	 * @throws UnmappableStep When the table declares no outputs.
	 *
	 * @spec openspec/specs/decision-tables/spec.md
	 */
	private function decisionOutputFields(array $table, array $step): array {
		$outputMapping = (array)($step['config']['outputMapping'] ?? []);
		$fields = [];
		foreach ((array)($table['outputs'] ?? []) as $output) {
			$name = trim((string)(((array)$output)['name'] ?? ''));
			if ($name !== '') {
				$fields[] = (string)($outputMapping[$name] ?? $name);
			}
		}

		if ($fields === []) {
			throw new UnmappableStep(message: 'the decision table "' . $step['key'] . '" declares no outputs to write');
		}

		return $fields;
	}//end decisionOutputFields()

	/**
	 * The decision-table step's configuration: the stored table and the mappings the step declared.
	 *
	 * @param string $storedKey The stored table's key.
	 * @param array<string, mixed> $config The retired configuration.
	 *
	 * @return array<string, mixed> The step configuration.
	 *
	 * @spec openspec/specs/decision-tables/spec.md
	 */
	private function decisionStep(string $storedKey, array $config): array {
		$step = ['tableRef' => $storedKey];
		foreach (['inputMapping', 'outputMapping'] as $mapping) {
			if (is_array($config[$mapping] ?? null) === true && $config[$mapping] !== []) {
				$step[$mapping] = $config[$mapping];
			}
		}

		return $step;
	}//end decisionStep()

	/**
	 * Read a stored decision table from OpenRegister's register by its dossiq key.
	 *
	 * @param string $key The table's dossiq key.
	 *
	 * @return array{0: string, 1: array<string, mixed>} The stored key and the table definition.
	 *
	 * @throws UnmappableStep When the table is not in the register, or the store is absent.
	 *
	 * @spec openspec/specs/decision-tables/spec.md
	 */
	private function decisionTable(string $key): array {
		try {
			$tables = $this->container->get(StoredDecisionTables::class);
		} catch (Throwable $e) {
			throw new UnmappableStep(message: 'the decision table "' . $key . '" could not be looked up: ' . $e->getMessage());
		}

		if ($tables instanceof StoredDecisionTables === false) {
			throw new UnmappableStep(message: 'the decision table "' . $key . '" could not be looked up');
		}

		$storedKey = $tables->keyFor(key: $key);
		try {
			$table = $tables->find(reference: $storedKey);
		} catch (Throwable $e) {
			throw new UnmappableStep(
				message: 'the decision table "' . $key . '" is not in OpenRegister\'s decision-tables register as "' . $storedKey . '": ' . $e->getMessage()
			);
		}

		if (is_array($table) === false || $table === []) {
			throw new UnmappableStep(message: 'OpenRegister\'s decision-table store is not available to read "' . $storedKey . '"');
		}

		return [$storedKey, $table];
	}//end decisionTable()

	/**
	 * An object write that stores the given item fields onto the stored case, and only those.
	 *
	 * @param array<int, string> $fields The fields to store.
	 * @param string             $output Where the write's result goes on the item.
	 *
	 * @return array{type: string, config: array<string, mixed>} The object-write step.
	 *
	 * @throws UnmappableStep When dossiq's register or case schema is not configured.
	 */
	private function caseWrite(array $fields, string $output): array {
		$register = $this->settingsService->getConfigValue(key: 'register');
		$schema = $this->settingsService->getConfigValue(key: 'case_schema');
		if ($register === '' || $schema === '') {
			throw new UnmappableStep(message: 'dossiq has no register or case schema configured to write the case to');
		}

		$map = [];
		foreach ($fields as $field) {
			$map[$field] = '{{ ' . $field . ' }}';
		}

		if (trim($output) === '') {
			$output = self::DEFAULT_OUTPUT;
		}

		return [
			'type' => self::OBJECT_WRITE,
			'config' => [
				'register' => $register,
				'schema' => $schema,
				'operation' => 'update',
				'match' => ['@self.uuid' => '{{ id }}'],
				'fields' => $map,
				'output' => $output,
			],
		];
	}//end caseWrite()
}//end class
