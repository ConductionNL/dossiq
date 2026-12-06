<?php

/**
 * Dossiq surface load events.
 *
 * The load events a page dispatches so other apps put their scripts on it:
 * the Files app's additional scripts and the Viewer's, both on the bare page
 * the bundle fetches once it opens an object's page. An event whose app is not installed is
 * skipped. Split out of {@see \OCA\Dossiq\Controller\DashboardController},
 * which keeps the pages and their initial state.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/document-zaakdossier/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Service\Support\PageAssets;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * Dispatches the load events of a page.
 *
 * @spec openspec/specs/document-zaakdossier/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class SurfaceLoadEvents {

	/**
	 * The load events every dossiq page dispatches: none.
	 *
	 * The Viewer's used to be here, so the files tab on an object's page could
	 * open a file over the page. Its scripts (viewer, text viewer, PDF viewer,
	 * the files reference widget) cost every page ~150-300 ms of the main
	 * thread before the app's own bundle ran, lists and dashboards included,
	 * which open no files. It now arrives with the files surfaces, which the
	 * bundle loads once it opens an object's page; the Viewer registers late
	 * handlers on each open, so loading after DOMContentLoaded is fine.
	 *
	 * @var list<string> Class names, looked up at run time.
	 *
	 * @spec openspec/changes/viewer-on-object-pages/specs/document-zaakdossier/spec.md
	 */
	public const PAGE_SURFACE_EVENTS = [];

	/**
	 * The load events behind the files browser's actions and the Viewer, dispatched on the bare files page only.
	 *
	 * @spec openspec/changes/viewer-on-object-pages/specs/document-zaakdossier/spec.md
	 *
	 * On this event the Files app and its plugins (files_sharing, text,
	 * versions, and whatever else is installed) register their file actions
	 * and New menu entries into the shared registries `@nextcloud/files`
	 * reads. Those scripts weigh megabytes, so the dossiq pages do not
	 * dispatch it; the bundle fetches the bare files page once it opens an
	 * object's page.
	 *
	 * @var list<string> Class names, looked up at run time because the Files app is not a dependency.
	 */
	public const FILES_SURFACE_EVENTS = [
		'OCA\\Files\\Event\\LoadAdditionalScriptsEvent',
		'OCA\\Viewer\\Event\\LoadViewer',
	];

	/**
	 * Constructor.
	 *
	 * @param IEventDispatcher $eventDispatcher Dispatches the load events.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		private readonly IEventDispatcher $eventDispatcher,
	) {
	}//end __construct()

	/**
	 * Dispatch the load events of a dossiq page.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function forPage(): void {
		$this->dispatchLoadEvents(eventClasses: self::PAGE_SURFACE_EVENTS);
	}//end forPage()

	/**
	 * Add the Files app's own script and dispatch its additional-scripts event.
	 *
	 * The Files app's own actions (download, delete, rename, favourite, move
	 * and copy, open in Files) are registered by its `init` script, which
	 * only the Files page loads; every other app's arrive on the
	 * additional-scripts event. Guarded on the server's script pipeline:
	 * `Util::addScript` (through `PageAssets`) reaches into `OC\AppScriptDependency`, which a unit
	 * test process does not autoload.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function forFiles(): void {
		if (class_exists('OC\\AppScriptDependency') === true) {
			(new PageAssets())->addScript(application: 'files', file: 'init');
		}

		$this->dispatchLoadEvents(eventClasses: self::FILES_SURFACE_EVENTS);
	}//end forFiles()

	/**
	 * Dispatch each load event whose class exists.
	 *
	 * @param list<string> $eventClasses The event classes.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function dispatchLoadEvents(array $eventClasses): void {
		foreach ($eventClasses as $eventClass) {
			if (class_exists($eventClass) === false) {
				continue;
			}

			$event = new $eventClass();
			if ($event instanceof Event) {
				$this->eventDispatcher->dispatchTyped($event);
			}
		}
	}//end dispatchLoadEvents()
}//end class
