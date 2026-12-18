<?php

/**
 * CaseHandleVerbListener declares `handle` in OpenRegister's catalogue, decided by the case schema's rules.
 *
 * Runs against the sibling OpenRegister checkout's own event classes.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-05-case-access-declared-not-guarded/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\CaseHandleVerbListener;
use OCA\Dossiq\Tests\Support\SiblingOpenRegister;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;

/**
 * The declaration round, with OpenRegister's real event.
 */
class CaseHandleVerbListenerTest extends TestCase {

	/**
	 * `handle` is declared by dossiq with rulesDecide set.
	 *
	 * @return void
	 */
	public function testDeclaresHandleForTheRulesToDecide(): void {
		SiblingOpenRegister::loadNamespace(namespace: 'Event');
		$eventClass = CaseHandleVerbListener::EVENT;
		$event = new $eventClass();

		(new CaseHandleVerbListener())->handle($event);

		$declared = $event->getDeclared();
		$this->assertSame('dossiq', $declared['handle']['app']);
		$this->assertTrue($declared['handle']['rulesDecide']);
	}//end testDeclaresHandleForTheRulesToDecide()

	/**
	 * Any other event is left alone.
	 *
	 * @return void
	 */
	public function testIgnoresOtherEvents(): void {
		$event = $this->createMock(Event::class);
		$event->expects($this->never())->method($this->anything());

		(new CaseHandleVerbListener())->handle($event);
		$this->addToAssertionCount(1);
	}//end testIgnoresOtherEvents()
}//end class
