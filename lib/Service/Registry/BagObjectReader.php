<?php

/**
 * Dossiq BagObjectReader.
 *
 * Asks integriq whether a BAG object exists.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Registry
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Registry;

use OCA\Dossiq\Kernel\Contracts\BagObjectReaderInterface;
use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Dossiq holds no BAG client (ADR-118). Integriq reads PDOK's BAG. This class
 * reaches integriq's read by class name at runtime, so dossiq installs and
 * runs without integriq.
 *
 * The answer always says whether the question was answered. "Not available"
 * is never folded into "not found": a guard that decides on the answer must
 * be able to tell an address the BAG does not hold from a read that did not
 * happen.
 *
 * @spec openspec/specs/bag-location-save-validation/spec.md#requirement-a-bag-location-is-checked-through-integriq-where-the-check-is-switched-on
 */
class BagObjectReader implements BagObjectReaderInterface {
	/**
	 * Integriq's BAG object read, below integriq's app namespace.
	 */
	public const INTEGRIQ_READER = 'PropertySource\\Provider\\BagObjectReader';

	/**
	 * The read was asked and gave no usable answer.
	 */
	public const REASON_UNREACHABLE = 'unreachable';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The service container.
	 * @param IAppManager $appManager Tells whether integriq is installed.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppManager $appManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether the BAG holds an object.
	 *
	 * @param string $type `pand`, `verblijfsobject` or `nummeraanduiding`.
	 * @param string $identificatie The 16-digit BAG identificatie.
	 *
	 * @return array{available:bool,reason:string,found:bool,simulated:bool}
	 *
	 * @spec openspec/specs/bag-location-save-validation/spec.md#requirement-a-bag-location-is-checked-through-integriq-where-the-check-is-switched-on
	 */
	#[Override]
	public function read(string $type, string $identificatie): array {
		$leaf = new IntegriqLeaf(container: $this->container, appManager: $this->appManager);
		$reader = $leaf->readerOr(relative: self::INTEGRIQ_READER, missing: self::REASON_NO_READER);
		if (is_string($reader) === true) {
			return self::unanswered(reason: $reader);
		}

		try {
			$answer = $reader->read($type, $identificatie);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq: the BAG object read failed', ['exception' => $e::class, 'message' => $e->getMessage()]);

			return self::unanswered(reason: self::REASON_UNREACHABLE);
		}

		return $this->normalised(answer: $answer, leaf: $leaf);
	}//end read()

	/**
	 * Whether a BAG read can run at all, without asking the BAG anything.
	 *
	 * @return string '' when integriq can read the BAG, else the reason it cannot.
	 *
	 * @spec openspec/specs/bag-location-save-validation/spec.md#requirement-the-location-dialog-shows-the-bag-check-state
	 */
	#[Override]
	public function readiness(): string {
		$leaf   = new IntegriqLeaf(container: $this->container, appManager: $this->appManager);
		$reader = $leaf->readerOr(relative: self::INTEGRIQ_READER, missing: self::REASON_NO_READER);

		if (is_string($reader) === true) {
			return $reader;
		}

		return '';
	}//end readiness()

	/**
	 * Integriq's answer in the shape this class promises, whatever came back.
	 *
	 * @param mixed        $answer What integriq's read returned.
	 * @param IntegriqLeaf $leaf   The leaf the answer came through, which words an unavailable answer.
	 *
	 * @return array{available:bool,reason:string,found:bool,simulated:bool}
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function normalised(mixed $answer, IntegriqLeaf $leaf): array {
		if (is_array($answer) === false
			|| is_bool($answer['available'] ?? null) === false
			|| is_bool($answer['found'] ?? null) === false
		) {
			return self::unanswered(reason: self::REASON_UNREACHABLE);
		}

		// An answer that does not say whether it is simulated is treated as one.
		$simulated = (($answer['simulated'] ?? true) !== false);

		if ($answer['available'] === false) {
			$reason = $leaf->unavailableReason(answer: $answer);

			return ['available' => false, 'reason' => $reason, 'found' => false, 'simulated' => $simulated];
		}

		return ['available' => true, 'reason' => '', 'found' => $answer['found'], 'simulated' => $simulated];
	}//end normalised()

	/**
	 * The answer for a question that was not answered.
	 *
	 * @param string $reason Why not.
	 *
	 * @return array{available:bool,reason:string,found:bool,simulated:bool}
	 */
	private static function unanswered(string $reason): array {
		return ['available' => false, 'reason' => $reason, 'found' => false, 'simulated' => false];
	}//end unanswered()
}//end class
