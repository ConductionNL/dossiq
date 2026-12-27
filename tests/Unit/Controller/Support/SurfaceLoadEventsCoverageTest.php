<?php

/**
 * SurfaceLoadEvents dispatch test with the Viewer installed.
 *
 * Declares the Viewer's load event, which a unit test process otherwise lacks,
 * so the files page's dispatch of an installed event is exercised.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/document-zaakdossier/spec.md
 */

declare(strict_types=1);

namespace OCA\Viewer\Event {

use PHPUnit\Framework\Attributes\CoversClass;

	use OCP\EventDispatcher\Event;

	if (class_exists('OCA\\Viewer\\Event\\LoadViewer', false) === false) {
		/**
		 * Stand-in for the Viewer app's load event.
		 */
		class LoadViewer extends Event {
		}//end class
	}
}

namespace OCA\Dossiq\Tests\Unit\Controller\Support {

	use OCA\Dossiq\Controller\Support\SurfaceLoadEvents;
	use OCP\EventDispatcher\Event;
	use OCP\EventDispatcher\IEventDispatcher;
	use PHPUnit\Framework\TestCase;

	/**
	 * With the Viewer installed the files page dispatches its load event, and only installed ones.
	 */
	#[CoversClass(\OCA\Dossiq\Controller\Support\SurfaceLoadEvents::class)]
	final class SurfaceLoadEventsCoverageTest extends TestCase {

		/**
		 * The files page dispatches the Viewer's event once and skips the absent Files app's.
		 *
		 * @return void
		 */
		public function testTheFilesPageDispatchesTheInstalledViewerEvent(): void {
			$dispatched = [];
			$dispatcher = $this->createMock(originalClassName: IEventDispatcher::class);
			$dispatcher->expects($this->atLeastOnce())->method('dispatchTyped')->willReturnCallback(
				callback: static function (Event $event) use (&$dispatched): void {
					$dispatched[] = $event::class;
				}
			);

			(new SurfaceLoadEvents(eventDispatcher: $dispatcher))->forFiles();

			$this->assertContains(needle: 'OCA\\Viewer\\Event\\LoadViewer', haystack: $dispatched);
			$this->assertSame(
				expected: array_values(array: array_filter(array: SurfaceLoadEvents::FILES_SURFACE_EVENTS, callback: 'class_exists')),
				actual: $dispatched
			);
		}//end testTheFilesPageDispatchesTheInstalledViewerEvent()
	}//end class
}
