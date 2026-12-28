<?php

/**
 * Moment templates keep the case type's templates of one moment and give each an id.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Notification;

use OCA\Dossiq\Kernel\Contracts\EmailTemplateServiceInterface;
use OCA\Dossiq\Service\Notification\InstanceNoticeFallback;
use OCA\Dossiq\Service\Notification\MomentTemplates;
use PHPUnit\Framework\TestCase;

class MomentTemplatesTest extends TestCase {

	public function testOnlyTemplatesOfTheMomentAreKeptEachWithAnId(): void {
		$service = $this->createMock(EmailTemplateServiceInterface::class);
		$service->expects($this->once())->method('listTemplates')->with('ct1')->willReturn([
			['id' => 't1', 'moment' => 'received'],
			['@self' => ['id' => 't2'], 'moment' => 'received'],
			['id' => 't3', 'moment' => 'closed'],
			['moment' => 'received'],
		]);
		$templates = new MomentTemplates($service, $this->createMock(InstanceNoticeFallback::class));

		$kept = $templates->onMoment('ct1', 'received');

		$this->assertSame(['t1', 't2'], array_column($kept, 'id'));
	}

	public function testNoTemplateOfTheMomentGivesAnEmptyList(): void {
		$service = $this->createMock(EmailTemplateServiceInterface::class);
		$service->method('listTemplates')->willReturn([['id' => 't1', 'moment' => 'closed']]);
		$templates = new MomentTemplates($service, $this->createMock(InstanceNoticeFallback::class));

		$this->assertSame([], $templates->onMoment('ct1', 'received'));
	}

	public function testTheInstanceTextIsSentThroughTheFallback(): void {
		$fallback = $this->createMock(InstanceNoticeFallback::class);
		$fallback->expects($this->once())->method('send')->with(['id' => 'c1'], 'received', 'first')->willReturn(true);
		$templates = new MomentTemplates($this->createMock(EmailTemplateServiceInterface::class), $fallback);

		$this->assertTrue($templates->sendInstanceText(['id' => 'c1'], 'received', 'first'));
	}
}
