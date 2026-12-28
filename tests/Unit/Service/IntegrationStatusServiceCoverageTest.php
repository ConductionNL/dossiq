<?php

/**
 * IntegrationStatusService template-status and non-event tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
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

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\DecisionDocument\TemplateAdapterChoice;
use OCA\Dossiq\Service\IntegrationStatusService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Covers what IntegrationStatusServiceTest leaves out.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\IntegrationStatusService::class)]
class IntegrationStatusServiceCoverageTest extends TestCase {

	/**
	 * The dispatcher.
	 *
	 * @var IEventDispatcher&MockObject
	 */
	private IEventDispatcher&MockObject $dispatcher;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->dispatcher = $this->createMock(originalClassName: IEventDispatcher::class);
	}//end setUp()

	/**
	 * Without the template choice wired, nothing is recorded about templates.
	 *
	 * @return void
	 */
	public function testNoTemplateChoiceRecordsNothing(): void {
		$this->dispatcher->expects($this->never())->method('dispatchTyped');
		$service = new IntegrationStatusService(eventDispatcher: $this->dispatcher, logger: $this->createMock(originalClassName: LoggerInterface::class));

		$this->assertNull(actual: $service->templatesStatus());
		$this->assertFalse(condition: $service->recordTemplates());
	}//end testNoTemplateChoiceRecordsNothing()

	/**
	 * A third adapter is reported as configured, named by its class.
	 *
	 * @return void
	 */
	public function testAThirdAdapterIsNamed(): void {
		$choice = $this->createMock(originalClassName: TemplateAdapterChoice::class);
		$choice->method('adapterFor')->with('custom')->willReturn('Acme\\DocAdapter');
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturn(' custom ');
		$service = new IntegrationStatusService(
			eventDispatcher: $this->dispatcher,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			templateChoice: $choice,
			appConfig: $config,
		);

		$this->assertSame(
			expected: ['status' => 'configured', 'message' => 'Acme\\DocAdapter renders the templates.'],
			actual: $service->templatesStatus()
		);
	}//end testAThirdAdapterIsNamed()

	/**
	 * A resolved class that builds something other than an event is not dispatched.
	 *
	 * @return void
	 */
	public function testANonEventIsNotDispatched(): void {
		$this->dispatcher->expects($this->never())->method('dispatchTyped');
		$notAnEvent = new class ('', '', '', '') {
			/**
			 * @param string $app     The app.
			 * @param string $key     The key.
			 * @param string $status  The status.
			 * @param string $message The message.
			 */
			public function __construct(public string $app, public string $key, public string $status, public string $message) {
			}
		};
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$service = new class ($this->dispatcher, $logger, $notAnEvent::class) extends IntegrationStatusService {
			/**
			 * @param IEventDispatcher $dispatcher The dispatcher.
			 * @param LoggerInterface  $logger     The logger.
			 * @param string           $resolved   The class every lookup answers.
			 */
			public function __construct(IEventDispatcher $dispatcher, LoggerInterface $logger, private readonly string $resolved) {
				parent::__construct(eventDispatcher: $dispatcher, logger: $logger);
			}

			/**
			 * Answer the non-event class.
			 *
			 * @param string $eventClass The class asked for.
			 *
			 * @return string|null
			 */
			protected function resolveEventClass(string $eventClass): ?string {
				return $this->resolved;
			}
		};

		$this->assertFalse(condition: $service->record(key: 'mailbox', status: 'configured', message: 'ok'));
	}//end testANonEventIsNotDispatched()
}//end class
