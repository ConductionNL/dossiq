<?php

/**
 * Dossiq Public Status Controller.
 *
 *  - GET /api/public/status/{token}
 *
 * One read-only answer for a case's public status page, whatever kind of link
 * the citizen holds. An OpenRegister access link is tried first, then a case
 * token minted before access links existed. When the case behind the link was
 * merged into another case, the answer is the surviving case and `mergedFrom`
 * names the case the link pointed at. Every failure, whether the token is
 * unknown, revoked or expired, or the public group may not read the case,
 * gets the same 404.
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

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Kernel\Contracts\CaseMergeServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Cases\PublicSurvivorView;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The status of a case for the holder of any public link.
 *
 * @spec openspec/specs/case-management/spec.md#requirement-the-public-status-page-opens-without-a-session-req-cm-84
 */
class PublicStatusController extends Controller {
	/**
	 * OpenRegister's public case token reader.
	 */
	private const TOKEN_SERVICE_CLASS = 'OCA\\OpenRegister\\Service\\CaseTokenService';

	/**
	 * An access link anchor: letters and digits only.
	 */
	private const ANCHOR = '/^[A-Za-z0-9]+$/';

	/**
	 * Constructor.
	 *
	 * @param string                    $appName         The app name.
	 * @param IRequest                  $request         The HTTP request.
	 * @param CaseMergeServiceInterface $mergeService    Follows `mergedInto` to its end.
	 * @param SettingsServiceInterface  $settingsService Register ids and OpenRegister's services.
	 * @param LoggerInterface           $logger          Logger.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly CaseMergeServiceInterface $mergeService,
		private readonly SettingsServiceInterface $settingsService,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The status of the case this token names.
	 *
	 * Ten a minute per address keeps a real link comfortable and makes guessing
	 * the token space pointless.
	 *
	 * @param string $token The public link token.
	 *
	 * @return JSONResponse `{object, label, timeline, source}`, plus `mergedFrom` for a merged case, or a uniform 404.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-the-public-status-page-opens-without-a-session-req-cm-84
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 10, period: 60)]
	public function show(string $token): JSONResponse {
		$view = new PublicSurvivorView(settingsService: $this->settingsService, logger: $this->logger);
		$answer = $this->answerFromLink(view: $view, token: $token) ?? $this->answerFromCaseToken(view: $view, token: $token);
		if ($answer === null) {
			return new JSONResponse(['message' => 'Not Found'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse($answer);
	}//end show()

	/**
	 * The answer through an OpenRegister access link, null when the token is not one.
	 *
	 * @param PublicSurvivorView $view  How the public sees a case.
	 * @param string             $token The public link token.
	 *
	 * @return array<string, mixed>|null The answer, or null.
	 */
	private function answerFromLink(PublicSurvivorView $view, string $token): array|null {
		if (preg_match(self::ANCHOR, $token) !== 1) {
			return null;
		}

		$link = $view->linkTo(anchor: $token);
		$caseId = (string)($link?->getSubjectId() ?? '');
		if ($link === null || $caseId === '') {
			return null;
		}

		$survivorId = $this->mergeService->resolveSurvivor(caseId: $caseId);
		$mergedFrom = null;
		$readId     = $caseId;
		if ($survivorId !== '' && $survivorId !== $caseId) {
			$mergedFrom = $caseId;
			$readId     = $survivorId;
		}

		$seen = $view->statusSeenThrough(link: $link, caseId: $readId);
		if ($seen === null) {
			return null;
		}

		return $this->withMerge(answer: $seen + ['source' => 'link'], mergedFrom: $mergedFrom);
	}//end answerFromLink()

	/**
	 * The answer through a case token minted before access links, null when it does not resolve.
	 *
	 * @param PublicSurvivorView $view  How the public sees a case.
	 * @param string             $token The public case token.
	 *
	 * @return array<string, mixed>|null The answer, or null.
	 */
	private function answerFromCaseToken(PublicSurvivorView $view, string $token): array|null {
		$resolved = $this->resolveToken(token: $token);
		$caseId   = (string)($resolved['object']['id'] ?? '');
		if ($caseId === '') {
			return null;
		}

		$answer = [
			'object'   => $resolved['object'],
			'label'    => (string)($resolved['label'] ?? ''),
			'timeline' => $resolved['timeline'] ?? null,
			'source'   => 'case-token',
		];

		$survivorId = $this->mergeService->resolveSurvivor(caseId: $caseId);
		if ($survivorId === '' || $survivorId === $caseId) {
			return $answer;
		}

		$survivor = $view->survivorSeenPublicly(caseId: $survivorId);
		if ($survivor === null) {
			return null;
		}

		return $this->withMerge(answer: ['object' => $survivor] + $answer, mergedFrom: $caseId);
	}//end answerFromCaseToken()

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

		return $answer + ['mergedFrom' => $mergedFrom];
	}//end withMerge()

	/**
	 * Resolve the token through OpenRegister, or answer nothing.
	 *
	 * @param string $token The token.
	 *
	 * @return array<string, mixed> The resolved payload, empty when it did not resolve.
	 */
	private function resolveToken(string $token): array {
		$tokens = $this->settingsService->getOpenRegisterClass(class: self::TOKEN_SERVICE_CLASS);
		if ($tokens === null || method_exists($tokens, 'resolve') === false) {
			return [];
		}

		try {
			$resolved = $tokens->resolve($token);
		} catch (Throwable $e) {
			$this->logger->debug('Dossiq: a public token did not resolve: ' . $e->getMessage());
			return [];
		}

		if (is_array($resolved) === false || is_array($resolved['object'] ?? null) === false) {
			return [];
		}

		return $resolved;
	}//end resolveToken()
}//end class
