<?php

/**
 * Woo Start From Listener Coverage Test
 *
 * A copy that fails is logged and swallowed, so creating the case never fails
 * because the earlier request could not be read.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/woo-case-type/spec.md#requirement-a-new-request-starts-from-the-configuration-of-an-earlier-one-req-wrc-005
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\DisclosureSearchPlansInterface;
use OCA\Dossiq\Kernel\Contracts\ObjectSchemaSlugResolverInterface;
use OCA\Dossiq\Listener\DisclosureStartFromListener;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Dossiq\Listener\DisclosureStartFromListener::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\EventObjectPayload::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SerialisedResult::class)]
class DisclosureStartFromListenerCoverageTest extends TestCase {

	/**
	 * A failing copy is logged with the case, the source and the error, and not rethrown.
	 *
	 * @return void
	 */
	public function testAFailedCopyIsLoggedAndSwallowed(): void {
		$plans = $this->createMock(originalClassName: DisclosureSearchPlansInterface::class);
		$plans->expects($this->once())
			->method('startFrom')
			->with('case-new', 'case-old')
			->willThrowException(new RuntimeException('register down'));
		$slugs = $this->createMock(originalClassName: ObjectSchemaSlugResolverInterface::class);
		$slugs->method('resolveFromPayload')->willReturn('case');
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with(
				'Dossiq Woo: the earlier request could not be copied',
				['case' => 'case-new', 'from' => 'case-old', 'error' => 'register down']
			);

		$entity = new ObjectEntity();
		$entity->setUuid('case-new');
		$entity->setObject(['wooStartFrom' => ' case-old ']);

		(new DisclosureStartFromListener(plans: $plans, slugResolver: $slugs, logger: $logger))
			->handle(new ObjectCreatedEvent($entity));
	}//end testAFailedCopyIsLoggedAndSwallowed()
}//end class
