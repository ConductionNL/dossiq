<?php

/**
 * Dossiq Public Status Answer.
 *
 * The status of a case for the holder of any public link, following a merge to the surviving case.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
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
 * @spec openspec/specs/case-management/spec.md#requirement-the-public-status-page-opens-without-a-session-req-cm-84
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Kernel\Contracts\CaseMergeServiceInterface;
use OCA\Dossiq\Service\Cases\PublicSurvivorView;

/**
 * Answers a public status request from an access link first, then from a case token.
 *
 * @spec openspec/specs/case-management/spec.md#requirement-the-public-status-page-opens-without-a-session-req-cm-84
 */
class PublicStatusAnswer {
	/**
	 * An access link anchor: letters and digits only.
	 */
	private const ANCHOR = '/^[A-Za-z0-9]+$/';

	/**
	 * Constructor.
	 *
	 * @param CaseMergeServiceInterface $mergeService Follows `mergedInto` to its end.
	 * @param PublicSurvivorView        $view         How the public sees a case.
	 * @param PublicCaseTokenReader     $tokens       Resolves a case token.
	 */
	public function __construct(
		private readonly CaseMergeServiceInterface $mergeService,
		private readonly PublicSurvivorView $view,
		private readonly PublicCaseTokenReader $tokens,
	) {
	}//end __construct()

	/**
	 * The answer for this token, null when it names nothing the public may read.
	 *
	 * @param string $token The public link token.
	 *
	 * @return array<string, mixed>|null The answer, or null for the uniform 404.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-the-public-status-page-opens-without-a-session-req-cm-84
	 */
	public function answer(string $token): array|null {
		return $this->fromLink(token: $token) ?? $this->fromCaseToken(token: $token);
	}//end answer()

	/**
	 * The answer through an OpenRegister access link, null when the token is not one.
	 *
	 * @param string $token The public link token.
	 *
	 * @return array<string, mixed>|null The answer, or null.
	 */
	private function fromLink(string $token): array|null {
		$link = $this->linkFor(token: $token);
		if ($link === null) {
			return null;
		}

		$merge = $this->mergeOf(caseId: (string)$link->getSubjectId());
		$seen  = $this->view->statusSeenThrough(link: $link, caseId: $merge['readId']);
		if ($seen === null) {
			return null;
		}

		return $this->withMerge(answer: ($seen + ['source' => 'link']), mergedFrom: $merge['mergedFrom']);
	}//end fromLink()

	/**
	 * The access link behind the token, null when there is none to follow.
	 *
	 * @param string $token The public link token.
	 *
	 * @return object|null The link.
	 */
	private function linkFor(string $token): object|null {
		if (preg_match(self::ANCHOR, $token) !== 1) {
			return null;
		}

		$link = $this->view->linkTo(anchor: $token);
		if ($link === null || (string)$link->getSubjectId() === '') {
			return null;
		}

		return $link;
	}//end linkFor()

	/**
	 * The answer through a case token minted before access links, null when it does not resolve.
	 *
	 * @param string $token The public case token.
	 *
	 * @return array<string, mixed>|null The answer, or null.
	 */
	private function fromCaseToken(string $token): array|null {
		$resolved = $this->tokens->resolve(token: $token);
		$caseId   = (string)($resolved['object']['id'] ?? '');
		if ($caseId === '') {
			return null;
		}

		$merge  = $this->mergeOf(caseId: $caseId);
		$answer = $this->tokenAnswer(resolved: $resolved);
		if ($merge['mergedFrom'] === null) {
			return $answer;
		}

		return $this->mergedTokenAnswer(answer: $answer, merge: $merge);
	}//end fromCaseToken()

	/**
	 * The answer of a merged case's token: the survivor read under the public group.
	 *
	 * @param array<string, mixed>                           $answer The answer for the case the token names.
	 * @param array{readId: string, mergedFrom: string|null} $merge  The survivor and the merged case.
	 *
	 * @return array<string, mixed>|null The answer, or null when the public may not read the survivor.
	 */
	private function mergedTokenAnswer(array $answer, array $merge): array|null {
		$survivor = $this->view->survivorSeenPublicly(caseId: $merge['readId']);
		if ($survivor === null) {
			return null;
		}

		return $this->withMerge(answer: (['object' => $survivor] + $answer), mergedFrom: $merge['mergedFrom']);
	}//end mergedTokenAnswer()

	/**
	 * A resolved case token as the answer the page reads.
	 *
	 * @param array<string, mixed> $resolved What the token service resolved.
	 *
	 * @return array<string, mixed> The answer.
	 */
	private function tokenAnswer(array $resolved): array {
		return [
			'object'   => $resolved['object'],
			'label'    => (string)($resolved['label'] ?? ''),
			'timeline' => ($resolved['timeline'] ?? null),
			'source'   => 'case-token',
		];
	}//end tokenAnswer()

	/**
	 * The case to read for a case, and the case it was merged from when it was merged.
	 *
	 * @param string $caseId The case the token names.
	 *
	 * @return array{readId: string, mergedFrom: string|null} The case to read and the merged case.
	 */
	private function mergeOf(string $caseId): array {
		$survivorId = $this->mergeService->resolveSurvivor(caseId: $caseId);
		if ($survivorId === '' || $survivorId === $caseId) {
			return ['readId' => $caseId, 'mergedFrom' => null];
		}

		return ['readId' => $survivorId, 'mergedFrom' => $caseId];
	}//end mergeOf()

	/**
	 * Name the merged case in an answer.
	 *
	 * @param array<string, mixed> $answer     The answer.
	 * @param string|null          $mergedFrom The case the link pointed at, null when it was not merged.
	 *
	 * @return array<string, mixed> The answer, with `mergedFrom` when the case was merged.
	 */
	private function withMerge(array $answer, ?string $mergedFrom): array {
		if ($mergedFrom === null) {
			return $answer;
		}

		return ($answer + ['mergedFrom' => $mergedFrom]);
	}//end withMerge()
}//end class
