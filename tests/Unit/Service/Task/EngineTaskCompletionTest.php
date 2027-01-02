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

namespace OCA\Dossiq\Tests\Unit\Service\Task;

use OCA\Dossiq\Service\Task\EngineTaskCompletion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * What a task is completed with keeps the task, answers, outcome and reason it was given.
 */
#[CoversClass(EngineTaskCompletion::class)]
class EngineTaskCompletionTest extends TestCase {
	/**
	 * Every value comes back as given, and the reason is optional.
	 *
	 * @return void
	 */
	public function testItKeepsWhatItWasGiven(): void {
		$full = new EngineTaskCompletion(taskId: 'task-1', data: ['verslag' => 'klaar'], outcome: 'rejected', comment: 'Onvoldoende');

		$this->assertSame('task-1', $full->taskId);
		$this->assertSame(['verslag' => 'klaar'], $full->data);
		$this->assertSame('rejected', $full->outcome);
		$this->assertSame('Onvoldoende', $full->comment);

		$this->assertNull((new EngineTaskCompletion(taskId: 'task-2', data: [], outcome: 'done'))->comment);
	}//end testItKeepsWhatItWasGiven()
}//end class
