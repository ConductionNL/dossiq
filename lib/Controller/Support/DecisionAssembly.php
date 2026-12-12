<?php

/**
 * Dossiq DecisionAssembly
 *
 * Assembles a case's decision, with its letter checked and linked, and answers each refusal.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-5
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\DecisionLetterInterface;
use OCA\Dossiq\Kernel\Contracts\AssessedDecisionInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use Psr\Log\LoggerInterface;

/**
 * The decision assembly of a case.
 *
 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-5
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
class DecisionAssembly {

	/**
	 * Constructor.
	 *
	 * @param AssessedDecisionInterface  $decisionService Decision service.
	 * @param IL10N                        $l10n            Translations for the refusal.
	 * @param LoggerInterface              $logger          Logger.
	 * @param DecisionLetterInterface|null $letters         Checks a chosen letter is on the case and links the
	 *        decision to its letter. Absent, no letter is checked and none is linked.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		private readonly AssessedDecisionInterface $decisionService,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
		private readonly ?DecisionLetterInterface $letters = null,
	) {
	}//end __construct()

	/**
	 * Assemble the besluit with its chosen letter, answering a refusal or failure as a response.
	 *
	 * @param string                                    $id     The case UUID.
	 * @param array{decisionData: mixed, letter: string} $choice The decision fields, and the chosen letter or ''.
	 *
	 * @return JSONResponse Created decision with assessment summary, or the error.
	 *
	 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-7
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function assemble(string $id, array $choice): JSONResponse {
		[$decisionData, $letter] = [$choice['decisionData'], $choice['letter']];
		try {
			$this->letters?->assertOnCase(caseId: $id, documentId: $letter);
			$result = $this->decisionService->assembleDecision(caseId: $id, decisionData: $decisionData, letter: $letter);
			return new JSONResponse($this->withLinkedLetter(result: $result, letter: $letter));
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_UNPROCESSABLE_ENTITY);
		} catch (RefusedException $e) {
			return $this->unseenPagesRefusal(error: $e, id: $id);
		} catch (\RuntimeException $e) {
			return $this->assemblyFailure(error: $e, id: $id);
		}
	}//end assemble()

	/**
	 * The refusal of a decision: one that waits for pages nobody has seen names those pages,
	 * any other (a case decided already) carries the core's sentence.
	 *
	 * @param RefusedException $error The refusal.
	 * @param string           $id    The case UUID.
	 *
	 * @return JSONResponse The refusal.
	 *
	 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-7
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T11
	 */
	private function unseenPagesRefusal(RefusedException $error, string $id): JSONResponse {
		if ($error->getRule() === 'decision-document-transition') {
			return new JSONResponse(['error' => $error->getRule(), 'message' => $error->getSentence()], $error->getStatus());
		}

		return new JSONResponse(
			[
				'error' => $error->getRule(),
				'message' => $this->l10n->t('The decision waits until every required page has been seen.'),
				'unseen' => $this->decisionService->unseenPages(caseId: $id),
			],
			$error->getStatus()
		);
	}//end unseenPagesRefusal()

	/**
	 * Log a failed besluit assembly and answer it as a server error.
	 *
	 * @param \RuntimeException $error The failure.
	 * @param string            $id    The case UUID.
	 *
	 * @return JSONResponse The error.
	 *
	 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-7
	 */
	private function assemblyFailure(\RuntimeException $error, string $id): JSONResponse {
		$this->logger->error(
			'WOO besluit assembly failed: ' . $error->getMessage(),
			['app' => 'dossiq','caseId' => $id],
		);
		return new JSONResponse(['error' => $error->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end assemblyFailure()

	/**
	 * The assembled decision with its chosen letter linked, when letters can be linked here.
	 *
	 * @param array<string, mixed> $result The assembled decision.
	 * @param string               $letter The chosen letter's document id, '' for none.
	 *
	 * @return array<string, mixed>
	 */
	private function withLinkedLetter(array $result, string $letter): array {
		if ($this->letters !== null) {
			$result['letter'] = $this->letters->linkDecision(result: $result, letter: $letter);
		}

		return $result;
	}//end withLinkedLetter()
}//end class
