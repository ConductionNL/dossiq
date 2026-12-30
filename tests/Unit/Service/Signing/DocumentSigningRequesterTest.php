<?php

/**
 * Unit tests for DocumentSigningRequester: filinq's signing request for a document.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Signing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Signing;

use OCA\Dossiq\Service\Signing\DocumentSigningRequester;
use OCA\Filinq\Event\DocumentSigningRequestedEvent;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\Dossiq\Tests\Support\FunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The level asked for, the event raised, and filinq's answer read back.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Signing\DocumentSigningRequester::class)]
class DocumentSigningRequesterTest extends TestCase {

	/**
	 * The requester with a dispatcher running the given handler and the configured level.
	 *
	 * @param callable             $handler The dispatcher's handling of the event.
	 * @param string|null          $level   The configured signing.level, or null for none.
	 * @param LoggerInterface|null $logger  The logger.
	 *
	 * @return DocumentSigningRequester
	 */
	private function requester(callable $handler, ?string $level=null, ?LoggerInterface $logger=null): DocumentSigningRequester {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback($handler);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default=''): string => ($app === 'dossiq' && $key === 'signing.level' && $level !== null) ? $level : $default
		);

		return new DocumentSigningRequester($dispatcher, $appConfig, ($logger ?? $this->createMock(LoggerInterface::class)));
	}//end requester()

	/**
	 * Filinq takes the request: the event carries the document, the signers in order and the level; the id comes back.
	 *
	 * @return void
	 */
	public function testATakenRequestAnswersFilinqsId(): void {
		$seen = null;
		$requester = $this->requester(
			static function (object $event) use (&$seen): void {
				$seen = $event;
				$event->setSigningRequestId('sr-7');
				$event->setHandled(true);
			},
			' AdES '
		);

		$answer = $requester->request('decision-1', 'Besluit Wmo', '4711', ['anna', 'pieter']);

		$this->assertSame(['requested' => true, 'requestId' => 'sr-7', 'reason' => '', 'level' => 'AdES'], $answer);
		$this->assertInstanceOf(DocumentSigningRequestedEvent::class, $seen);
		$this->assertSame('dossiq', $seen->getSourceApp());
		$this->assertSame('decision-1', $seen->getSubjectId());
		$this->assertSame('decision-1', $seen->getExternalReference());
		$this->assertSame('Besluit Wmo', $seen->getSubjectLabel());
		$this->assertSame('4711', $seen->getDocumentReference());
		$this->assertSame([['userId' => 'anna'], ['userId' => 'pieter']], $seen->getSigners());
		$this->assertSame('AdES', $seen->getSignatureLevel());
		$this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $seen->getCorrelationId());
	}//end testATakenRequestAnswersFilinqsId()

	/**
	 * Nobody handles the event, or a handler leaves no id: not taken, and logged.
	 *
	 * @return void
	 */
	public function testAnUnhandledOrIdlessRequestIsNotTaken(): void {
		foreach ([
			'nobody'  => static function (object $event): void {
			},
			'no id'   => static function (object $event): void {
				$event->setHandled(true);
			},
			'not set' => static function (object $event): void {
				$event->setSigningRequestId('sr-1');
			},
		] as $case => $handler) {
			$logger = $this->createMock(LoggerInterface::class);
			$logger->expects($this->once())->method('warning')->with('Dossiq: filinq did not take the signing request', ['subjectId' => 'd', 'level' => 'SES']);

			$answer = $this->requester($handler, null, $logger)->request('d', 'l', 'f', []);

			$this->assertSame(['requested' => false, 'requestId' => '', 'reason' => 'not-taken', 'level' => 'SES'], $answer, $case);
		}
	}//end testAnUnhandledOrIdlessRequestIsNotTaken()

	/**
	 * A dispatcher that throws: not taken, logged with the exception class.
	 *
	 * @return void
	 */
	public function testAThrowingDispatchIsNotTaken(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Dossiq: the signing request could not be raised',
			['exception' => RuntimeException::class, 'message' => 'listener broke']
		);
		$requester = $this->requester(
			static function (object $event): void {
				throw new RuntimeException('listener broke');
			},
			'QES',
			$logger
		);

		$this->assertSame(['requested' => false, 'requestId' => '', 'reason' => 'not-taken', 'level' => 'QES'], $requester->request('d', 'l', 'f', ['anna']));
	}//end testAThrowingDispatchIsNotTaken()

	/**
	 * The level is the configured one when filinq knows it, else SES.
	 *
	 * @return void
	 */
	public function testTheLevelIsAKnownConfiguredLevelOrSes(): void {
		$noop = static function (object $event): void {
		};
		$this->assertSame('SES', $this->requester($noop)->level());
		$this->assertSame('QES', $this->requester($noop, 'QES')->level());
		$this->assertSame('AdES', $this->requester($noop, "\tAdES\n")->level());
		$this->assertSame('SES', $this->requester($noop, 'qes')->level());
		$this->assertSame('SES', $this->requester($noop, 'eIDAS')->level());
		$this->assertSame('SES', $this->requester($noop, '')->level());
	}//end testTheLevelIsAKnownConfiguredLevelOrSes()

	/**
	 * Drop the function overrides a test put in place.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * Without filinq's request event or its provenance class nothing is dispatched.
	 *
	 * @return void
	 */
	public function testWithoutFilinqsClassesNothingIsRequested(): void {
		foreach ([DocumentSigningRequester::REQUESTED_EVENT, DocumentSigningRequester::PROVENANCE] as $absent) {
			FunctionShadow::override('class_exists', static fn (string $class, bool $autoload = true): bool => ($class === $absent ? false : \class_exists($class, $autoload)));
			$dispatched = 0;
			$requester = $this->requester(
				static function () use (&$dispatched): void {
					$dispatched++;
				}
			);

			$answer = $requester->request('d', 'l', 'f', ['anna']);

			$this->assertSame(['requested' => false, 'requestId' => '', 'reason' => DocumentSigningRequester::REASON_NO_FILINQ, 'level' => 'SES'], $answer, $absent);
			$this->assertSame(0, $dispatched, $absent);
		}
	}//end testWithoutFilinqsClassesNothingIsRequested()
}//end class
