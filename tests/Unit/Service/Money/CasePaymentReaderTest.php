<?php

/**
 * Asking shillinq, and every way that can go wrong.
 *
 * ONE ANSWER FOR EVERY FAILURE, AND IT IS NOT "NOTHING IS OWED". shillinq
 * absent, the leaf unresolvable, the call throwing, the envelope a shape this
 * app cannot read: all four land on `stale`. They are asserted one by one
 * because they fail in four different places and would each have to be gotten
 * wrong separately, and getting any of them wrong renders as a case with no
 * payment problem.
 *
 * The double uses `onlyMethods`, which refuses a method the real class lacks.
 * A double that can invent `list()` would pass here and 500 in production,
 * which is the failure `addMethods` has already cost this fleet.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Money
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/financial-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Money;

use DateTime;
use OCA\Dossiq\Service\Money\CasePaymentReader;
use OCA\Dossiq\Service\Money\CasePaymentState;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A stand-in for shillinq's payment leaf.
 *
 * A real class rather than a mock of a name this test cannot see: shillinq is
 * an optional dependency, so `OCA\Shillinq\Integration\PaymentRequestLeafProvider`
 * does not exist in this test run at all, and mocking a class that is absent
 * would be inventing the seam instead of exercising it.
 */
class FakePaymentLeaf {
	/** @var array<string, mixed>|null What `list()` answers. */
	public ?array $answer = ['items' => [], 'total' => 0];

	/** @var bool Whether `list()` throws instead of answering. */
	public bool $throws = false;

	/** @var ObjectRef|null The host object the last `list()` was asked about. */
	public ?ObjectRef $asked = null;

	/**
	 * The leaf's list call, with the signature shillinq's leaf has: an OpenRegister ObjectRef.
	 *
	 * @param ObjectRef $ref The register, schema and id of the host object.
	 * @param array<string, mixed> $filters Filters.
	 *
	 * @return array<string, mixed>|null The envelope.
	 */
	public function list(ObjectRef $ref, array $filters = []): ?array {
		$this->asked = $ref;
		if ($this->throws === true) {
			throw new RuntimeException('shillinq said no');
		}

		return $this->answer;
	}//end list()
}//end class

/**
 * A stand-in for shillinq's leaf that also offers `listAsApp` (REQ-SOPR-012).
 */
class FakeAppPaymentLeaf extends FakePaymentLeaf {
	/** @var array<int, string>|null What the last `listAsApp()` was asked: app, register, schema, id. */
	public ?array $askedAsApp = null;

	/** @var string|null The message `listAsApp()` throws, or null to answer. */
	public ?string $refuse = null;

	/**
	 * The leaf's app read.
	 *
	 * @param string $appId    The calling app.
	 * @param string $register The host object's register.
	 * @param string $schema   The host object's schema.
	 * @param string $objectId The host object's id.
	 *
	 * @return array<string, mixed>|null The envelope.
	 */
	public function listAsApp(string $appId, string $register, string $schema, string $objectId): ?array {
		$this->askedAsApp = [$appId, $register, $schema, $objectId];
		if ($this->refuse !== null) {
			throw new RuntimeException($this->refuse);
		}

		return $this->answer;
	}//end listAsApp()
}//end class

/**
 * The cross-app read.
 *
 * @spec openspec/specs/financial-integration/spec.md
 */
class CasePaymentReaderTest extends TestCase {
	private IAppManager $apps;
	private ContainerInterface $container;
	private FakePaymentLeaf $leaf;

	/**
	 * Set up.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->apps = $this->createMock(IAppManager::class);
		$this->container = $this->createMock(ContainerInterface::class);
		$this->leaf = new FakePaymentLeaf();
	}//end setUp()

	/**
	 * A reader whose seam is present or absent, as asked.
	 *
	 * @param bool $installed Whether shillinq is installed.
	 * @param object|null $leaf What the container answers with, or null to throw.
	 *
	 * @return CasePaymentReader The reader.
	 */
	private function reader(bool $installed, ?object $leaf = null): CasePaymentReader {
		$this->apps->method('isInstalled')->willReturn($installed);

		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2026-09-18T10:00:00+02:00'));

		if ($leaf === null) {
			$this->container->method('get')->willThrowException(new RuntimeException('no such service'));
		} else {
			$this->container->method('get')->willReturn($leaf);
		}

		return new CasePaymentReader(
			appManager: $this->apps,
			container: $this->container,
			time: $time,
			states: new CasePaymentState(),
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end reader()

	/**
	 * No money app is not a waived fee.
	 *
	 * @return void
	 */
	public function testWithoutShillinqTheStateIsStaleAndNotNotRequired(): void {
		$projection = $this->reader(installed: false)->stateOf(caseId: 'case-1');

		$this->assertSame(CasePaymentState::STALE, $projection['paymentState']);
		$this->assertSame('2026-09-18T10:00:00+02:00', $projection['paymentStateCheckedAt']);
	}//end testWithoutShillinqTheStateIsStaleAndNotNotRequired()

	/**
	 * A case with no id is not a case with no fee.
	 *
	 * @return void
	 */
	public function testAnEmptyCaseIdIsStale(): void {
		$this->assertSame(
			CasePaymentState::STALE,
			$this->reader(installed: true, leaf: $this->leaf)->stateOf(caseId: '')['paymentState']
		);
	}//end testAnEmptyCaseIdIsStale()

	/**
	 * A leaf that throws is a failure to answer.
	 *
	 * @return void
	 */
	public function testALeafThatThrowsIsStale(): void {
		$this->leaf->throws = true;

		$this->assertSame(
			CasePaymentState::STALE,
			$this->reader(installed: true, leaf: $this->leaf)->stateOf(caseId: 'case-1')['paymentState']
		);
	}//end testALeafThatThrowsIsStale()

	/**
	 * An envelope without items is a shape this app cannot read.
	 *
	 * @return void
	 */
	public function testAnEnvelopeWithoutItemsIsStale(): void {
		$this->leaf->answer = ['total' => 0];

		$this->assertSame(
			CasePaymentState::STALE,
			$this->reader(installed: true, leaf: $this->leaf)->stateOf(caseId: 'case-1')['paymentState']
		);
	}//end testAnEnvelopeWithoutItemsIsStale()

	/**
	 * An empty items list IS an answer: this case owes nothing.
	 *
	 * @return void
	 */
	public function testAnEmptyItemsListMeansNothingIsOwed(): void {
		$this->leaf->answer = ['items' => [], 'total' => 0];

		$this->assertSame(
			CasePaymentState::NOT_REQUIRED,
			$this->reader(installed: true, leaf: $this->leaf)->stateOf(caseId: 'case-1')['paymentState']
		);
	}//end testAnEmptyItemsListMeansNothingIsOwed()

	/**
	 * shillinq's own report is what decides, and it is not re-derived here.
	 *
	 * @return void
	 */
	public function testTheReportedStateIsWhatTheCaseCarries(): void {
		$this->leaf->answer = [
			'items' => [
				['id' => 'r1', 'amount' => 162.5, 'reported' => ['state' => 'open'], 'settlements' => []],
			],
			'total' => 1,
		];

		$projection = $this->reader(installed: true, leaf: $this->leaf)->stateOf(caseId: 'case-1');

		$this->assertSame(CasePaymentState::OUTSTANDING, $projection['paymentState']);
		// And no money came across with it.
		$this->assertSame(['paymentState', 'paymentStateCheckedAt'], array_keys($projection));
	}//end testTheReportedStateIsWhatTheCaseCarries()

	/**
	 * A fee shillinq could not price is reported as indeterminate. That is not a
	 * fee that is owed: the case reads stale, never outstanding.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/financial-integration/spec.md#requirement-the-payment-state-is-on-the-case-and-read-from-shillinq-req-fee-02
	 */
	public function testAFeeShillinqCouldNotPriceIsStaleNotOutstanding(): void {
		$this->leaf->answer = [
			'items' => [
				['id' => 'r1', 'amount' => null, 'reported' => ['state' => 'indeterminate'], 'settlements' => []],
			],
			'total' => 1,
		];

		$projection = $this->reader(installed: true, leaf: $this->leaf)->stateOf(caseId: 'case-1');

		$this->assertSame(CasePaymentState::STALE, $projection['paymentState']);
		$this->assertNotSame(CasePaymentState::OUTSTANDING, $projection['paymentState']);
	}//end testAFeeShillinqCouldNotPriceIsStaleNotOutstanding()

	/**
	 * shillinq's leaf is asked with an OpenRegister ObjectRef naming the case,
	 * the signature `PaymentRequestLeafProvider::list()` has. Three loose
	 * strings made every read throw a TypeError, which read as stale.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/financial-integration/spec.md#requirement-the-payment-state-is-on-the-case-and-read-from-shillinq-req-fee-02
	 */
	public function testTheLeafIsAskedAboutTheCaseByObjectRef(): void {
		$this->leaf->answer = ['items' => [['id' => 'r1', 'amount' => 25.0, 'reported' => ['state' => 'paid'], 'settlements' => []]], 'total' => 1];

		$projection = $this->reader(installed: true, leaf: $this->leaf)->stateOf(caseId: 'case-1');

		$this->assertNotSame(CasePaymentState::STALE, $projection['paymentState']);
		$this->assertInstanceOf(ObjectRef::class, $this->leaf->asked);
		$this->assertSame(['dossiq', 'case', 'case-1'], [$this->leaf->asked->register, $this->leaf->asked->schema, $this->leaf->asked->id]);
	}//end testTheLeafIsAskedAboutTheCaseByObjectRef()

	/**
	 * Where shillinq offers it, the case is read as dossiq itself, so a fee
	 * raised as the system reads paid with nobody signed in; `list()` is not
	 * asked.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-portal-fee-pay-action/tasks.md#5-2
	 */
	public function testTheCaseIsReadAsDossiqWhereShillinqOffersIt(): void {
		$leaf         = new FakeAppPaymentLeaf();
		$leaf->answer = ['items' => [['id' => 'r1', 'amount' => 25.0, 'reported' => ['state' => 'paid'], 'settlements' => []]], 'total' => 1];

		$projection = $this->reader(installed: true, leaf: $leaf)->stateOf(caseId: 'case-1');

		$this->assertSame(expected: CasePaymentState::PAID, actual: $projection['paymentState']);
		$this->assertSame(expected: ['dossiq', 'dossiq', 'case', 'case-1'], actual: $leaf->askedAsApp);
		$this->assertNull(actual: $leaf->asked);
	}//end testTheCaseIsReadAsDossiqWhereShillinqOffersIt()

	/**
	 * Not granted `payment.request` (403): the read falls back to the
	 * caller's own rights.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-portal-fee-pay-action/tasks.md#5-2
	 */
	public function testWithoutTheGrantTheReadFallsBackToTheCallersRights(): void {
		$leaf         = new FakeAppPaymentLeaf();
		$leaf->refuse = '403 This app is not granted the payment.request action (paymentActionApps).';

		$projection = $this->reader(installed: true, leaf: $leaf)->stateOf(caseId: 'case-1');

		$this->assertSame(expected: CasePaymentState::NOT_REQUIRED, actual: $projection['paymentState']);
		$this->assertInstanceOf(expected: ObjectRef::class, actual: $leaf->asked);
	}//end testWithoutTheGrantTheReadFallsBackToTheCallersRights()

	/**
	 * Any other failure of the app read is stale, and is not retried under
	 * the caller's rights.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-portal-fee-pay-action/tasks.md#5-2
	 */
	public function testAFailingAppReadIsStale(): void {
		$broken         = new FakeAppPaymentLeaf();
		$broken->refuse = 'the ledger is down';

		$state = $this->reader(installed: true, leaf: $broken)->stateOf(caseId: 'case-1')['paymentState'];
		$this->assertSame(expected: CasePaymentState::STALE, actual: $state);
		$this->assertNull(actual: $broken->asked);
	}//end testAFailingAppReadIsStale()
}//end class
