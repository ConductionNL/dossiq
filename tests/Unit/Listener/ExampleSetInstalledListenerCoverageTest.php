<?php

/**
 * ExampleSetInstalledListener tenant-anchor failure coverage tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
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
 *
 * @spec openspec/specs/tenant-compliance/spec.md
 */

declare(strict_types=1);


namespace OCA\OpenRegister\Event {

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

	if (class_exists(ExampleSetInstalledEvent::class) === false) {
		/**
		 * The shape of OpenRegister's event, for an OpenRegister checkout that predates it.
		 */
		class ExampleSetInstalledEvent extends \OCP\EventDispatcher\Event {
			/**
			 * Constructor.
			 *
			 * @param string             $set  The set.
			 * @param array<int, string> $apps The apps.
			 * @param bool               $ok   Whether it arrived whole.
			 */
			public function __construct(private readonly string $set, private readonly array $apps, private readonly bool $ok) {
				parent::__construct();
			}

			/**
			 * The set.
			 *
			 * @return string
			 */
			public function getSet(): string {
				return $this->set;
			}

			/**
			 * Whether the app brought a fragment.
			 *
			 * @param string $app The app.
			 *
			 * @return bool
			 */
			public function brought(string $app): bool {
				return in_array($app, $this->apps, true);
			}
		}
	}
}

namespace OCA\Dossiq\Tests\Unit\Listener {

	use OCA\Dossiq\Kernel\Contracts\CaseRecordGrantsBackfillInterface;
	use OCA\Dossiq\Kernel\Contracts\TenantServiceInterface;
	use OCA\Dossiq\Listener\ExampleSetInstalledListener;
	use OCA\Dossiq\Service\Access\CaseRecordLookup;
	use OCA\OpenRegister\Event\ExampleSetInstalledEvent;
	use PHPUnit\Framework\TestCase;
	use Psr\Log\LoggerInterface;
	use RuntimeException;

	/**
	 * A tenant whose audit anchor cannot be made is logged, and the next one is still anchored.
	 */
	#[CoversClass(\OCA\Dossiq\Listener\ExampleSetInstalledListener::class)]
	#[UsesClass(\OCA\Dossiq\Service\Support\ReferenceId::class)]
	class ExampleSetInstalledListenerCoverageTest extends TestCase {

		/**
		 * A failing anchor is logged with its tenant and set; the other tenants are still anchored.
		 *
		 * @return void
		 */
		public function testFailingAnchorIsLoggedAndTheRestAnchored(): void {
			$lookup = $this->createMock(originalClassName: CaseRecordLookup::class);
			$lookup->method('everyRowOf')->willReturnCallback(
				static fn (string $schema): array => (['tenantMandate' => [['tenantRef' => 'org-a'], ['tenantRef' => 'org-b']]][$schema] ?? [])
			);
			$tenants  = $this->createMock(originalClassName: TenantServiceInterface::class);
			$anchored = [];
			$tenants->method('ensureAuditAnchor')->willReturnCallback(
				static function (string $organisationUuid) use (&$anchored): bool {
					$anchored[] = $organisationUuid;
					if ($organisationUuid === 'org-a') {
						throw new RuntimeException('anchor table locked');
					}

					return true;
				}
			);
			$logger = $this->createMock(originalClassName: LoggerInterface::class);
			$logger->expects($this->once())->method('error')->with(
				'Dossiq: the audit anchor of tenant {tenant} could not be made after example set {set}',
				['tenant' => 'org-a', 'set' => 'zuiddrecht', 'exception' => 'anchor table locked']
			);

			$listener = new ExampleSetInstalledListener(
				grants: $this->createMock(originalClassName: CaseRecordGrantsBackfillInterface::class),
				tenants: $tenants,
				lookup: $lookup,
				logger: $logger
			);
			$listener->handle(event: new ExampleSetInstalledEvent(set: 'zuiddrecht', apps: ['dossiq'], ok: true));

			$this->assertSame(expected: ['org-a', 'org-b'], actual: $anchored);
		}//end testFailingAnchorIsLoggedAndTheRestAnchored()
	}//end class
}
