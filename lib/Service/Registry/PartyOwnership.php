<?php

/**
 * Who owns a party: integriq's answer, or `local` without integriq.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Registry
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://conduction.nl
 *
 * @spec openspec/specs/party-pages/spec.md#requirement-a-party-says-which-source-owns-it-and-a-source-owned-party-offers-no-plain-delete
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Registry;

use OCA\Dossiq\Support\FleetAppId as Fleet;
use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;

/**
 * Asks integriq's ownership read for one object. The answer always carries
 * `mode` and `sourceOwned`, so a page can gate on it with or without integriq.
 *
 * @spec openspec/specs/party-pages/spec.md#requirement-a-party-says-which-source-owns-it-and-a-source-owned-party-offers-no-plain-delete
 */
final class PartyOwnership {
	/**
	 * Integriq's ownership read, relative to its namespace.
	 *
	 * @var string
	 */
	public const READ = 'Service\Ownership\RecordOwnershipServiceInterface';

	/**
	 * The modes in which an external source owns the record.
	 *
	 * @var array<int, string>
	 */
	public const SOURCE_MODES = ['source', 'source with local additions'];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container  Where integriq's ownership service is looked up.
	 * @param IAppManager        $appManager Says whether integriq is on this instance.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppManager $appManager,
	) {
	}//end __construct()

	/**
	 * Who owns the object. Integriq's failures are not caught: the caller says 503.
	 *
	 * @param string $id The object's uuid.
	 *
	 * @return array<string, mixed> Integriq's answer with `sourceOwned`, or a local answer with a `reason`.
	 *
	 * @spec openspec/specs/party-pages/spec.md#requirement-a-party-says-which-source-owns-it-and-a-source-owned-party-offers-no-plain-delete
	 */
	public function forObject(string $id): array {
		if (Fleet::isInstalled(appManager: $this->appManager, canonical: 'integriq') === false) {
			return self::local(reason: IntegriqLeaf::REASON_NOT_INSTALLED);
		}

		$read = $this->ownershipRead();
		if ($read === null) {
			return self::local(reason: 'ownership-read-missing');
		}

		$answer = self::answerOf(state: $read->forObject($id));
		if (is_array($answer) === false || is_string($answer['mode'] ?? null) === false) {
			return self::local(reason: 'ownership-answer-unreadable');
		}

		$answer['sourceOwned'] = in_array($answer['mode'], self::SOURCE_MODES, true);

		return $answer;
	}//end forObject()

	/**
	 * Integriq's ownership read service, or null when it is missing or has no `forObject`.
	 *
	 * @return object|null
	 */
	private function ownershipRead(): ?object {
		$read = Fleet::getService(container: $this->container, canonical: 'integriq', relative: self::READ);
		if ($read === null || method_exists($read, 'forObject') === false) {
			return null;
		}

		return $read;
	}//end ownershipRead()

	/**
	 * The array form of integriq's ownership state, empty when it has none.
	 *
	 * @param mixed $state What integriq's ownership read returned.
	 *
	 * @return mixed
	 */
	private static function answerOf(mixed $state): mixed {
		if (is_object($state) === true && method_exists($state, 'toArray') === true) {
			return $state->toArray();
		}

		return [];
	}//end answerOf()

	/**
	 * The answer for a record nobody outside dossiq owns.
	 *
	 * @param string $reason Why integriq was not asked or gave no answer.
	 *
	 * @return array<string, mixed> The local answer.
	 *
	 * @spec openspec/specs/party-pages/spec.md#requirement-a-party-says-which-source-owns-it-and-a-source-owned-party-offers-no-plain-delete
	 */
	private static function local(string $reason): array {
		return [
			'mode'        => 'local',
			'sourceOwned' => false,
			'reason'      => $reason,
		];
	}//end local()
}//end class
