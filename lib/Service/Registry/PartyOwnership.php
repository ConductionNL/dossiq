<?php

/**
 * Who owns a party: integriq's answer, or `local` without integriq.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Registry
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version GIT: <git-id>
 * @link https://conduction.nl
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Registry;

use OCA\Dossiq\Support\FleetAppId;
use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;

/**
 * Asks integriq's ownership read for one object. The answer always carries
 * `mode` and `sourceOwned`, so a page can gate on it with or without integriq.
 *
 * @spec openspec/changes/party-ownership-from-integriq/specs/party-pages/spec.md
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
	 * @param ContainerInterface $container  Resolves integriq's read.
	 * @param IAppManager        $appManager Detects whether integriq is installed.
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
	 * @spec openspec/changes/party-ownership-from-integriq/specs/party-pages/spec.md
	 */
	public function forObject(string $id): array {
		if (FleetAppId::isInstalled(appManager: $this->appManager, canonical: 'integriq') === false) {
			return self::local(reason: IntegriqLeaf::REASON_NOT_INSTALLED);
		}

		$read = FleetAppId::getService(container: $this->container, canonical: 'integriq', relative: self::READ);
		if ($read === null || method_exists($read, 'forObject') === false) {
			return self::local(reason: 'ownership-read-missing');
		}

		$state  = $read->forObject($id);
		$answer = [];
		if (is_object($state) === true && method_exists($state, 'toArray') === true) {
			$answer = $state->toArray();
		}

		if (is_array($answer) === false || is_string($answer['mode'] ?? null) === false) {
			return self::local(reason: 'ownership-answer-unreadable');
		}

		$answer['sourceOwned'] = in_array($answer['mode'], self::SOURCE_MODES, true);

		return $answer;
	}//end forObject()

	/**
	 * The answer for a record nobody outside dossiq owns.
	 *
	 * @param string $reason Why integriq was not asked or gave no answer.
	 *
	 * @return array<string, mixed> The local answer.
	 *
	 * @spec openspec/changes/party-ownership-from-integriq/specs/party-pages/spec.md
	 */
	private static function local(string $reason): array {
		return [
			'mode'        => 'local',
			'sourceOwned' => false,
			'reason'      => $reason,
		];
	}//end local()
}//end class
