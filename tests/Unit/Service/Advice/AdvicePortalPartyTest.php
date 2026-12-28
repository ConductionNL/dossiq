<?php

/**
 * Unit tests for addressing an advice task to the advisory body's portal party.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Advice
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Advice;

use OCA\Dossiq\Kernel\Contracts\AdvisoryBodyServiceInterface;
use OCA\Dossiq\Service\Advice\AdvicePortalParty;
use PHPUnit\Framework\TestCase;

/**
 * An advice task goes to the body's portal party when the body has a usable portal subject, and stays internal otherwise.
 *
 * @covers \OCA\Dossiq\Service\Advice\AdvicePortalParty
 * @uses   \OCA\Dossiq\Portal\PortalTaskSeam
 *
 * @spec openspec/changes/advice-onto-task/design.md
 */
class AdvicePortalPartyTest extends TestCase {

	/**
	 * The built task every case starts from.
	 *
	 * @return array<string, mixed>
	 */
	private function built(): array {
		return ['task' => ['title' => 'Advice', 'performerType' => 'internal'], 'metadata' => ['kind' => 'advice']];
	}//end built()

	/**
	 * A party over a body service that knows `$bodies` by id.
	 *
	 * @param array<string, array<string, mixed>> $bodies The bodies by id.
	 *
	 * @return AdvicePortalParty
	 */
	private function party(array $bodies): AdvicePortalParty {
		$service = $this->createMock(AdvisoryBodyServiceInterface::class);
		$service->method('findById')->willReturnCallback(static fn (string $id): ?array => ($bodies[$id] ?? null));

		return new AdvicePortalParty($service);
	}//end party()

	/**
	 * A body with a portal subject receives the task as an external party, with the upload rules.
	 *
	 * @return void
	 */
	public function testABodyWithAPortalSubjectGetsAnExternalTask(): void {
		$result = $this->party(['b1' => ['portalSubject' => '  kvk-123  ']])->address($this->built(), ' b1 ');

		$this->assertSame('external', $result['task']['performerType']);
		$this->assertSame('party:kvk-123', $result['task']['assignee']);
		$this->assertSame('party:kvk-123', $result['metadata']['partyReference']);
		$this->assertSame(['app' => 'dossiq', 'action' => 'completeAdviceTask'], $result['metadata']['completeVia']);
		$this->assertSame(AdvicePortalParty::UPLOAD, $result['metadata']['upload']);
		$this->assertSame('Advice', $result['task']['title']);
		$this->assertSame('advice', $result['metadata']['kind']);
	}//end testABodyWithAPortalSubjectGetsAnExternalTask()

	/**
	 * Without a body id, a body service, a known body or an active body the task is returned unchanged.
	 *
	 * @return void
	 */
	public function testNoUsableBodyLeavesTheTaskAlone(): void {
		$bodies = ['off' => ['portalSubject' => 'kvk-1', 'active' => false]];

		$this->assertSame($this->built(), $this->party($bodies)->address($this->built(), ''));
		$this->assertSame($this->built(), $this->party($bodies)->address($this->built(), 'unknown'));
		$this->assertSame($this->built(), $this->party($bodies)->address($this->built(), 'off'));
		$this->assertSame($this->built(), (new AdvicePortalParty())->address($this->built(), 'b1'));
	}//end testNoUsableBodyLeavesTheTaskAlone()

	/**
	 * A body without a portal subject, or whose subject holds whitespace, is not addressed.
	 *
	 * @return void
	 */
	public function testAnUnusablePortalSubjectLeavesTheTaskAlone(): void {
		$bodies = ['none' => ['name' => 'Body'], 'blank' => ['portalSubject' => '   '], 'spaced' => ['portalSubject' => 'two words']];

		foreach (['none', 'blank', 'spaced'] as $id) {
			$this->assertSame($this->built(), $this->party($bodies)->address($this->built(), $id), $id);
		}
	}//end testAnUnusablePortalSubjectLeavesTheTaskAlone()
}//end class
