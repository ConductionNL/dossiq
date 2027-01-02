<?php

/**
 * Whether a document's approval route has finished, as decidiq answers it.
 *
 * 🔑 dossiq READS, decidiq DECIDES. The route, its steps, who may act on each
 * one, what a step's silence means and when the whole thing has concluded are
 * decidiq's, and they are not reimplemented here. This class asks one
 * question, gets one answer, and turns it into the sentence a handler reads
 * beside the document.
 *
 * 🔴 A DOCUMENT WITH NO ROUTE IS NOT A DOCUMENT WAITING ON ONE. Most documents
 * on most instances have never been near an approval route, and refusing them
 * would break the forward-only lifecycle for everybody to serve a feature
 * almost nobody uses. So the absent answers are all permissive and they are
 * distinguishable from each other: decidiq not installed, decidiq installed
 * and this document has no route, and this document has a route that has
 * cleared all read as "go ahead", and only an OPEN route refuses.
 *
 * 🔴 THE LOOKUP IS DUCK-TYPED, WHICH IS WHY IT GOES THROUGH FleetNamespaces. A
 * container `get()` on a class that is not there THROWS, and an
 * `isInstalled('decidesk')` against an instance running `decidiq` returns
 * false without erroring, which would make this guard silently permit
 * everything. `FleetNamespaces` asks for both identities, newest first.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\CaseDocuments
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/besluitvorming-leaf/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseDocuments;

use OCA\Dossiq\Kernel\Contracts\DocumentApprovalClearanceInterface;
use OCA\Dossiq\Support\FleetNamespaces;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Reads decidiq's clearance answer for one document.
 *
 * @spec openspec/specs/besluitvorming-leaf/spec.md
 */
class DocumentApprovalClearance implements DocumentApprovalClearanceInterface {

	/**
	 * The clearance answer for a document nobody routed, and for an instance
	 * with no decidiq.
	 *
	 * `routed` is what separates the two from a route that HAS cleared, which
	 * answers the same `cleared: true`. The Files-tab marker needs that
	 * difference: "no marker" and "approved" are different rows.
	 *
	 * @var array{routed: bool, cleared: bool, waitingOn: array<int, array<string, mixed>>}
	 */
	public const NOT_ROUTED = ['routed' => false, 'cleared' => true, 'waitingOn' => []];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The service container, for the
	 *                                      duck-typed decidiq lookup.
	 * @param LoggerInterface $logger The logger. A decidiq that throws costs
	 *                                its own answer and nothing else: a
	 *                                document lifecycle that stopped working
	 *                                because a sibling app raised would be a
	 *                                worse failure than the one this guards.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * What decidiq says about one document's approval routes.
	 *
	 * @param string $documentId The informatieobject UUID.
	 * @param string $schema The subject schema slug decidiq knows it under.
	 *
	 * @return array{routed: bool, cleared: bool, waitingOn: array<int, array<string, mixed>>}
	 *         The answer, or NOT_ROUTED when decidiq cannot answer.
	 *
	 * @spec openspec/specs/besluitvorming-leaf/spec.md
	 */
	#[Override]
	public function forDocument(string $documentId, string $schema = 'informatieobject'): array {
		$documentId = trim($documentId);
		if ($documentId === '') {
			return self::NOT_ROUTED;
		}

		$services = $this->decidiq();
		if ($services === null) {
			// No decidiq on this instance. Every document is unrouted, which
			// is the state every document was in before this change.
			return self::NOT_ROUTED;
		}

		return $this->askDecidiq(services: $services, subject: ['app' => 'dossiq', 'document' => $documentId, 'schema' => $schema]);
	}//end forDocument()

	/**
	 * Decidiq's route and clearance services, null when either is not on this instance.
	 *
	 * @return array{routes: object, clearance: object}|null The two services.
	 */
	private function decidiq(): ?array {
		$routeService     = FleetNamespaces::getService(container: $this->container, canonical: 'decidiq', relative: 'Service\\ApprovalRouteService');
		$clearanceService = FleetNamespaces::getService(container: $this->container, canonical: 'decidiq', relative: 'Service\\SubjectClearanceService');
		if ($routeService === null || $clearanceService === null) {
			return null;
		}

		return ['routes' => $routeService, 'clearance' => $clearanceService];
	}//end decidiq()

	/**
	 * Ask decidiq for the document's routes and their clearance.
	 *
	 * @param array{routes: object, clearance: object}               $services Decidiq's two services.
	 * @param array{app: string, document: string, schema: string} $subject  The document, as it is logged.
	 *
	 * @return array{routed: bool, cleared: bool, waitingOn: array<int, array<string, mixed>>} The answer.
	 */
	private function askDecidiq(array $services, array $subject): array {
		try {
			$routes = $services['routes']->routesWithStagesFor(subject: $subject['document']);
			if (is_array($routes) === false || $routes === []) {
				return self::NOT_ROUTED;
			}

			$clearance = $services['clearance']->clearanceFor(routes: $routes);
		} catch (Throwable $e) {
			$message = 'Dossiq could not read the approval clearance of document ' . $subject['document'] . ': ' . $e->getMessage();
			$this->logger->warning($message, $subject);

			return self::NOT_ROUTED;
		}

		return ['routed' => true, 'cleared' => (($clearance['cleared'] ?? false) === true), 'waitingOn' => (array)($clearance['waitingOn'] ?? [])];
	}//end askDecidiq()

	/**
	 * The sentence a refusal carries: the route and the step it waits on.
	 *
	 * "Not cleared" on its own makes somebody open decidiq and read three
	 * screens to learn one name, which is the reason decidiq's own clearance
	 * answer names them and this one passes them through rather than
	 * summarising them away.
	 *
	 * @param array{routed: bool, cleared: bool, waitingOn: array<int, array<string, mixed>>} $clearance The answer.
	 *
	 * @return string The reason, or the empty string when nothing is waiting.
	 *
	 * @spec openspec/specs/besluitvorming-leaf/spec.md
	 */
	#[Override]
	public function describe(array $clearance): string {
		$parts = [];
		foreach ((array)($clearance['waitingOn'] ?? []) as $entry) {
			if (is_array($entry) === true) {
				$parts[] = $this->waitingPart(entry: $entry);
			}
		}

		// Nothing waiting, or nothing readable waiting, joins to the empty string.
		return implode('; ', $parts);
	}//end describe()

	/**
	 * One waiting entry as a phrase: the route, the step and who it waits on.
	 *
	 * @param array<string, mixed> $entry The waiting entry.
	 *
	 * @return string The phrase.
	 *
	 * @spec openspec/specs/besluitvorming-leaf/spec.md
	 */
	private function waitingPart(array $entry): string {
		$step = trim((string)($entry['stageName'] ?? ''));
		$actor = trim((string)($entry['actor'] ?? ''));

		$part = self::routeOf(entry: $entry);
		if ($step !== '') {
			$part .= ', step "' . $step . '"';
		}

		if ($actor !== '') {
			$part .= ', waiting on ' . $actor;
		}

		return $part;
	}//end waitingPart()

	/**
	 * The route an entry waits in, by name, or 'an approval route' when it has none.
	 *
	 * @param array<string, mixed> $entry The waiting entry.
	 *
	 * @return string The route.
	 *
	 * @spec openspec/specs/besluitvorming-leaf/spec.md
	 */
	private static function routeOf(array $entry): string {
		$route = trim((string)($entry['routeName'] ?? ($entry['route'] ?? '')));
		if ($route === '') {
			return 'an approval route';
		}

		return $route;
	}//end routeOf()
}//end class
