<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Service
 * @package   OCA\Dossiq\Service\Support
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Support;

use OCA\Dossiq\Kernel\AppIdentity;
use Throwable;

/**
 * The machinery every "project this onto an OpenRegister flow" migration needs.
 *
 * Dossiq had three of them (automatic actions, workflow definitions,
 * endorsement routes) and they were converging on the same 120 lines: resolve
 * FlowService without hard-depending on it, index the already-projected flows
 * by provenance marker, write one without letting a single failure abort the
 * rest. Copying that a third time is how the copies drift.
 *
 * Two classes use this trait: WorkflowTemplateFlowMigrator and
 * AutomaticActionFlowMigrator. The endorsement-route migrator went with the
 * parafering runtime (proposals-are-cases). AutomaticActionFlowMigrator takes
 * the marker index and the outcome rule from here and keeps its own
 * flowService() and writeFlow(), whose log lines differ from these.
 *
 * The consuming class supplies MARKER_PREFIX, a logger and a container.
 *
 * @spec openspec/specs/workflow-definitions-to-flow/spec.md
 */
trait ProjectsOntoFlows {

	/**
	 * How many flows to read per page when indexing by marker.
	 *
	 * @var integer
	 */
	/**
	 * OpenRegister's flow service, resolved by name.
	 *
	 * Named as a constant because getting it wrong is silent: the container
	 * throws, the migration reports "OpenRegister exposes no FlowService" and
	 * exits 0, which reads as "nothing to do" rather than "I looked in the
	 * wrong place". Extracting this trait did exactly that by dropping the
	 * `\Flow\` segment, and no unit test caught it, because the container is
	 * a mock that answers to any id.
	 *
	 * @var string
	 */
	private const FLOW_SERVICE = 'OCA\\OpenRegister\\Service\\Flow\\FlowService';

	private const FLOW_PAGE = 100;

	/**
	 * OpenRegister's flow version service, resolved by name like FLOW_SERVICE.
	 *
	 * @var string
	 */
	private const FLOW_VERSIONS = 'OCA\\OpenRegister\\Service\\Flow\\FlowVersionService';

	/**
	 * The reason OpenRegister gives when a definition change meets a published head.
	 *
	 * `FlowLifecycleRefused::REASON_IMMUTABLE`, read off the exception by its
	 * `getReason()` so dossiq does not type against OpenRegister's service layer.
	 *
	 * @var string
	 */
	private const REASON_IMMUTABLE = 'version-immutable';

	/**
	 * Resolve OpenRegister's FlowService, or null when it is absent.
	 *
	 * Resolved by name rather than type-hinted, so dossiq keeps building and
	 * testing on an instance where OpenRegister is not installed.
	 *
	 * @return object|null The service.
	 */
	private function flowService(): ?object {
		try {
			return $this->container->get(self::FLOW_SERVICE);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Flow projection could not resolve FlowService: ' . $e->getMessage(),
				['app' => AppIdentity::APP_ID]
			);

			return null;
		}

	}//end flowService()

	/**
	 * Map every already-projected flow by its provenance marker.
	 *
	 * Resolved by marker rather than by name: a name is editable in the flow
	 * editor, and a re-run matching on one would mint a second flow the moment
	 * somebody renamed the first.
	 *
	 * @param object $flowService OpenRegister's FlowService.
	 *
	 * @return array<string, string> Marker to flow uuid.
	 */
	private function existingByMarker(object $flowService): array {
		$map = [];
		$offset = 0;

		while (true) {
			$page = $flowService->findAll(AppIdentity::APP_ID, null, null, self::FLOW_PAGE, $offset);
			if (is_array($page) === false || $page === []) {
				return $map;
			}

			foreach ($page as $flow) {
				$notes = (string)($flow->getNotes() ?? '');
				if (str_starts_with($notes, self::MARKER_PREFIX) === true) {
					$map[$notes] = (string)$flow->getUuid();
				}
			}

			if (count($page) < self::FLOW_PAGE) {
				return $map;
			}

			$offset += self::FLOW_PAGE;
		}

	}//end existingByMarker()

	/**
	 * Write one flow, never letting a single failure abort the rest.
	 *
	 * @param object                                                                   $flowService OpenRegister's FlowService.
	 * @param array{document: array<string, mixed>, marker: string, uuid: string|null} $write       The flow document, its provenance marker and the existing flow uuid (null to create).
	 *
	 * @return array{outcome: string, marker: string, detail: string} The outcome row.
	 */
	private function writeFlow(object $flowService, array $write): array {
		try {
			[$flow, $drafted] = $this->saveOrOpenDraft(flowService: $flowService, write: $write);
		} catch (Throwable $e) {
			return $this->failedFlowRow(error: $e, marker: $write['marker']);
		}

		$detail = ('flow ' . (string)$flow->getUuid());
		if ($drafted === true) {
			$detail .= ' (written to a new draft; the published version keeps serving until the draft is published)';
		}

		return ['outcome' => $this->outcomeFor(uuid: $write['uuid']), 'marker' => $write['marker'], 'detail' => $detail];

	}//end writeFlow()

	/**
	 * Log a flow that could not be written and report it as a failed row.
	 *
	 * @param Throwable $error  What went wrong.
	 * @param string    $marker The provenance marker.
	 *
	 * @return array{outcome: string, marker: string, detail: string} The outcome row.
	 */
	private function failedFlowRow(Throwable $error, string $marker): array {
		$this->logger->error(
			$this->flowWriteFailureMessage(),
			['app' => AppIdentity::APP_ID, 'marker' => $marker, 'exception' => $error->getMessage()]
		);

		return ['outcome' => 'failed', 'marker' => $marker, 'detail' => $error->getMessage()];
	}//end failedFlowRow()

	/**
	 * Save the flow, or write it to a new draft when its published version is immutable.
	 *
	 * A projection whose source changed after its flow was published: OpenRegister
	 * keeps a published version immutable and edits go to a draft. Open one, as the
	 * flow editor does, and write the projection there; the published version keeps
	 * serving until someone publishes the draft. Anything else is a real failure
	 * and stays one.
	 *
	 * @param object                                                                   $flowService OpenRegister's FlowService.
	 * @param array{document: array<string, mixed>, marker: string, uuid: string|null} $write       The flow document, its marker and the existing flow uuid.
	 *
	 * @return array{0: object, 1: bool} The saved flow and whether it went to a new draft.
	 *
	 * @throws Throwable When the save fails for any other reason.
	 */
	private function saveOrOpenDraft(object $flowService, array $write): array {
		$uuid = $write['uuid'];
		try {
			return [$flowService->save($write['document'], $uuid), false];
		} catch (Throwable $e) {
			if ($uuid === null || $this->isPublishedHeadRefusal(error: $e) === false) {
				throw $e;
			}
		}

		$this->container->get(self::FLOW_VERSIONS)->createDraft($flowService->find($uuid));

		return [$flowService->save($write['document'], $uuid), true];
	}//end saveOrOpenDraft()

	/**
	 * The log line for a flow that could not be written.
	 *
	 * A user of this trait overrides it to name what it projects.
	 *
	 * @return string The log message.
	 *
	 * @spec openspec/specs/workflow-definitions-to-flow/spec.md
	 */
	protected function flowWriteFailureMessage(): string {
		return 'Dossiq: could not project onto a flow';

	}//end flowWriteFailureMessage()

	/**
	 * Whether a save was refused because the flow's head is a published version.
	 *
	 * @param Throwable $error What the save threw.
	 *
	 * @return bool True for OpenRegister's immutable-version refusal.
	 */
	private function isPublishedHeadRefusal(Throwable $error): bool {
		if (method_exists($error, 'getReason') === false) {
			return false;
		}

		return $error->getReason() === self::REASON_IMMUTABLE;

	}//end isPublishedHeadRefusal()

	/**
	 * Whether writing against this uuid counts as a create or an update.
	 *
	 * @param string|null $uuid The existing flow uuid, or null.
	 *
	 * @return string Either `created` or `updated`.
	 */
	private function outcomeFor(?string $uuid): string {
		if ($uuid === null) {
			return 'created';
		}

		return 'updated';

	}//end outcomeFor()

	/**
	 * Decode a field the schema stores as a JSON-encoded string.
	 *
	 * `steps` and `transitions` are declared as strings holding JSON, which is
	 * ADR-065's named cost of this model: they are opaque to OpenRegister. Rows
	 * written before that were stored as native arrays, so both are accepted.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return array<int, array<string, mixed>> The decoded list.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function decodeList(mixed $value): array {
		return (new RowList())->from(value: $value);
	}//end decodeList()

}//end trait
