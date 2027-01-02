<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener\Support;

use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;

/**
 * A pre-save listener that reads a case type: the schema from the settings, the
 * effective case type from the resolver, and a log for what could not be read.
 *
 * The three dependencies every such listener takes, declared once.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @implements IEventListener<Event>
 *
 * @spec exclude A shared constructor for listeners; no behaviour of its own.
 */
abstract class CaseTypeReadingListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface  $settingsService The schema the listener checks against.
	 * @param CaseTypeResolverInterface $resolver        The effective case type, inherited parts included.
	 * @param LoggerInterface           $logger          Says why a case type could not be read.
	 */
	public function __construct(
		protected readonly SettingsServiceInterface $settingsService,
		protected readonly CaseTypeResolverInterface $resolver,
		protected readonly LoggerInterface $logger,
	) {
	}//end __construct()
}//end class
