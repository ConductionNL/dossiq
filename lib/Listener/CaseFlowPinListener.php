<?php

/**
 * Dossiq case flow pin listener.
 *
 * A new case is pinned to the workflow definition it resolves to, as it is
 * created. OpenRegister moves a case on the edges of ONE definition: the one
 * the case pins, else the single active definition matching its case type and
 * route. A case type with two active definitions on the same route (a
 * backfilled "(basis)" flow next to the flow a package installed) left an
 * unpinned case with no edges at all there: every move answered "not declared
 * on this schema", while dossiq itself offered the moves of the default route.
 * Pinning the case to the definition dossiq resolves hands OpenRegister that
 * same choice, and a newer version published later leaves the case where it
 * was, as the workflow-variants spec says.
 *
 * Runs on the pre-persist create event and only fills a gap: a pin the writer
 * gave is kept, and a case on another route than the resolved definition is
 * left unpinned for OpenRegister to match.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/workflow-variants/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\Support\PreSaveCheck;
use OCA\Dossiq\Listener\Support\SchemaMembership;
use OCA\Dossiq\Service\Support\ReferenceId;
use OCA\Dossiq\Service\WorkflowTemplateLoader;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Pin a new case to the workflow definition it resolves to.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/workflow-variants/spec.md
 */
class CaseFlowPinListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Names the case schema.
	 * @param WorkflowTemplateLoader   $templates       Resolves the definition a case runs on.
	 * @param LoggerInterface          $logger          Structured logger.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly WorkflowTemplateLoader $templates,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Pin a case about to be created that names no definition.
	 *
	 * An update keeps the pin the case was created with, or the lack of one.
	 *
	 * @param Event $event The event OpenRegister dispatched.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/workflow-variants/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		$creating = null;
		if ($event instanceof ObjectCreatingEvent) {
			$creating = $event;
		}

		$this->pin(event: $creating);
	}//end handle()

	/**
	 * Write the pin a new case lacks.
	 *
	 * @param ObjectCreatingEvent|null $event The pre-persist create, null for any other save.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/workflow-variants/spec.md
	 */
	private function pin(?ObjectCreatingEvent $event): void {
		if ($event === null) {
			return;
		}

		$case = $this->caseBeingCreated(event: $event);
		if ($case === null || $this->pinOf(case: $case) !== '') {
			return;
		}

		$definition = $this->definitionFor(case: $case);
		$definitionId = (new ReferenceId())->idOf(value: $definition);
		if ($definitionId === '' || $this->onAnotherRoute(case: $case, definition: $definition) === true) {
			return;
		}

		$pin = ['workflowTemplate' => $definitionId, 'workflowVersion' => (int)($definition['version'] ?? 1)];
		$event->setModifiedData(array_merge($event->getModifiedData(), $pin));
	}//end pin()

	/**
	 * The case a create is about to store, with what earlier listeners added; null for anything else.
	 *
	 * @param ObjectCreatingEvent $event The pre-persist create.
	 *
	 * @return array<string, mixed>|null
	 */
	private function caseBeingCreated(ObjectCreatingEvent $event): ?array {
		$payload = (new PreSaveCheck(logger: $this->logger))->read(entity: $event->getObject(), check: 'case flow pin listener');
		$expected = (string)$this->settingsService->getConfigValue('case_schema');
		if ($payload === null || (new SchemaMembership())->belongsTo(object: $payload, expected: $expected) === false) {
			return null;
		}

		return array_merge($payload, $event->getModifiedData());
	}//end caseBeingCreated()

	/**
	 * The definition the case resolves to, or [] when it has none or it cannot be read.
	 *
	 * @param array<string, mixed> $case The case as the save will leave it.
	 *
	 * @return array<string, mixed>
	 */
	private function definitionFor(array $case): array {
		if ((new ReferenceId())->idOf(value: ($case['caseType'] ?? null)) === '') {
			return [];
		}

		try {
			return ($this->templates->getTemplateForCase(case: $case) ?? []);
		} catch (Throwable $e) {
			$this->logger->debug(
				'Dossiq: the workflow definition of a new case could not be resolved to pin it',
				['caseType' => (new ReferenceId())->idOf(value: ($case['caseType'] ?? null)), 'error' => $e->getMessage()]
			);
			return [];
		}
	}//end definitionFor()

	/**
	 * The definition the case pins, or ''.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return string
	 */
	private function pinOf(array $case): string {
		return (new ReferenceId())->idOf(value: ($case['workflowTemplate'] ?? null));
	}//end pinOf()

	/**
	 * Whether the case names a route the definition is not on.
	 *
	 * @param array<string, mixed> $case       The case.
	 * @param array<string, mixed> $definition The resolved definition.
	 *
	 * @return bool True when both name a route and the routes differ.
	 */
	private function onAnotherRoute(array $case, array $definition): bool {
		$caseRoute = trim((string)($case['variant'] ?? ''));
		$definitionRoute = trim((string)($definition['variant'] ?? ''));

		return $caseRoute !== '' && $definitionRoute !== '' && $caseRoute !== $definitionRoute;
	}//end onAnotherRoute()
}//end class
