<?php

/**
 * InstanceNoticeFallback: the instance text goes out only on a declared, switched-on moment.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-declared-moment-without-a-case-type-template-gets-the-instance-text-req-ntx-002
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Notification;

use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Service\Notification\ApplicantMessage;
use OCA\Dossiq\Service\Notification\InstanceNoticeFallback;
use OCA\Dossiq\Service\Transitions\CaseStatusStore;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * When the instance text goes out, and with what.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Notification\InstanceNoticeFallback::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReferenceId::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\CaseTypeHandling::class)]
class InstanceNoticeFallbackTest extends TestCase {

	/**
	 * The calls to ApplicantMessage::send, as their named arguments.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $sends = [];

	/**
	 * The logger the fallback is built with; a NullLogger when unset.
	 *
	 * @var LoggerInterface|null
	 */
	private ?LoggerInterface $logger = null;

	/**
	 * A fallback over a case type with these notification moments.
	 *
	 * @param mixed                $declared The case type's notificationMoments.
	 * @param bool                 $sent     What the send answers.
	 * @param array<string, mixed> $extra    More case type fields.
	 *
	 * @return InstanceNoticeFallback
	 */
	private function fallback(mixed $declared, bool $sent = true, array $extra = []): InstanceNoticeFallback {
		$caseTypes = $this->createMock(CaseTypeResolverInterface::class);
		$caseTypes->method('effectiveCaseType')->willReturn(value: ['id' => 'ct-1', 'notificationMoments' => $declared] + $extra);
		$messages = $this->createMock(ApplicantMessage::class);
		$messages->method('declares')->willReturnCallback(
			callback: static function (array $caseType, string $moment): bool {
				foreach ((array)($caseType['notificationMoments'] ?? []) as $entry) {
					if (($entry['moment'] ?? '') === $moment) {
						return (($entry['enabled'] ?? true) !== false);
					}
				}

				return false;
			}
		);
		$messages->method('send')->willReturnCallback(
			callback: function (array $case, array $caseType, string $moment, string $template, array $context = []) use ($sent): array {
				$this->sends[] = ['moment' => $moment, 'template' => $template, 'context' => $context];
				$reason = 'no-address';
				if ($sent === true) {
					$reason = '';
				}

				return ['sent' => $sent, 'reason' => $reason];
			}
		);
		$statuses = $this->createMock(CaseStatusStore::class);
		$statuses->method('lookupStatusName')->with('st-2')->willReturn(value: 'In behandeling');

		return new InstanceNoticeFallback(caseTypes: $caseTypes, messages: $messages, statuses: $statuses, logger: ($this->logger ?? new NullLogger()));
	}//end fallback()

	/**
	 * The case the tests send for.
	 *
	 * @return array<string, mixed>
	 */
	private static function case(): array {
		return ['id' => 'case-1', 'title' => 'Dakkapel', 'caseType' => ['id' => 'ct-1'], 'status' => 'st-2'];
	}//end case()

	/**
	 * Whether the fallback sends for this moment of the case.
	 *
	 * @param InstanceNoticeFallback    $fallback   The fallback.
	 * @param string                    $moment     The moment.
	 * @param string                    $occurrence The occurrence.
	 * @param array<string, mixed>|null $case       The case; the standard one when null.
	 *
	 * @return boolean
	 */
	private function sendsFor(InstanceNoticeFallback $fallback, string $moment, string $occurrence, ?array $case = null): bool {
		return $fallback->send(case: ($case ?? self::case()), moment: $moment, occurrence: $occurrence);
	}//end sendsFor()

	/**
	 * A declared status change sends the status-changed text with the status name, keyed once per occurrence.
	 *
	 * @return void
	 */
	public function testADeclaredStatusChangeSendsTheInstanceText(): void {
		$this->assertTrue(
			condition: $this->sendsFor(
				fallback: $this->fallback(declared: [['moment' => 'status-changed']]),
				moment: 'status-changed',
				occurrence: 'st-2@t1'
			)
		);
		$this->assertSame(
			expected: [
				[
					'moment' => 'status-changed',
					'template' => 'status-changed',
					'context' => [
						'subject' => 'Dakkapel',
						'dedupeKey' => 'message-moment:status-changed:instance:case-1:st-2@t1',
						'status' => 'In behandeling',
					],
				],
			],
			actual: $this->sends
		);
	}//end testADeclaredStatusChangeSendsTheInstanceText()

	/**
	 * A decision is declared as case-decided and sends the decision-made text.
	 *
	 * @return void
	 */
	public function testADecisionIsDeclaredAsCaseDecided(): void {
		$this->assertTrue(
			condition: $this->sendsFor(
				fallback: $this->fallback(declared: [['moment' => 'case-decided', 'enabled' => true]]),
				moment: 'decision-made',
				occurrence: 'd-1'
			)
		);
		$this->assertSame(expected: 'case-decided', actual: $this->sends[0]['moment']);
		$this->assertSame(expected: 'decision-made', actual: $this->sends[0]['template']);
		$this->assertArrayNotHasKey(key: 'status', array: $this->sends[0]['context']);
	}//end testADecisionIsDeclaredAsCaseDecided()

	/**
	 * An undeclared moment, one switched off, the close and a case without a type send nothing.
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-declared-moment-without-a-case-type-template-gets-the-instance-text-req-ntx-002
	 *
	 * @return void
	 */
	public function testNoMailWhereNoneWentBefore(): void {
		$this->assertFalse(
			condition: $this->sendsFor(
				fallback: $this->fallback(declared: [['moment' => 'case-received']]),
				moment: 'status-changed',
				occurrence: 'st-2'
			)
		);
		$this->assertFalse(condition: $this->sendsFor(fallback: $this->fallback(declared: null), moment: 'decision-made', occurrence: 'd-1'));
		$this->assertFalse(
			condition: $this->sendsFor(
				fallback: $this->fallback(declared: [['moment' => 'status-changed']]),
				moment: 'decision-made',
				occurrence: 'd-1'
			)
		);
		$this->assertFalse(
			condition: $this->sendsFor(
				fallback: $this->fallback(declared: [['moment' => 'status-changed', 'enabled' => false]]),
				moment: 'status-changed',
				occurrence: 'st-2'
			)
		);
		$this->assertFalse(
			condition: $this->sendsFor(
				fallback: $this->fallback(declared: [['moment' => 'status-changed']]),
				moment: 'case-closed',
				occurrence: ''
			)
		);
		$this->assertFalse(
			condition: $this->sendsFor(
				fallback: $this->fallback(declared: [['moment' => 'status-changed']]),
				moment: 'status-changed',
				occurrence: 'st-2',
				case: ['id' => 'case-1']
			)
		);
		$this->assertSame(expected: [], actual: $this->sends);
	}//end testNoMailWhereNoneWentBefore()

	/**
	 * A case type whose automaticMessages list leaves the instance text out sends nothing; one that names it sends.
	 *
	 * @return void
	 */
	public function testAnExplicitAutomaticMessagesListDecides(): void {
		$without = ['handling' => ['automaticMessages' => ['ontvangstbevestiging']]];
		$with = ['handling' => ['automaticMessages' => ['ontvangstbevestiging', 'status-changed']]];

		$this->assertFalse(
			condition: $this->sendsFor(
				fallback: $this->fallback(declared: [['moment' => 'status-changed']], extra: $without),
				moment: 'status-changed',
				occurrence: 'st-2'
			)
		);
		$this->assertSame(expected: [], actual: $this->sends);
		$this->assertTrue(
			condition: $this->sendsFor(
				fallback: $this->fallback(declared: [['moment' => 'status-changed']], extra: $with),
				moment: 'status-changed',
				occurrence: 'st-2'
			)
		);
	}//end testAnExplicitAutomaticMessagesListDecides()

	/**
	 * A send that did not go out (no address) is not counted.
	 *
	 * @return void
	 */
	public function testANoticeThatDidNotGoOutIsNotCounted(): void {
		$this->assertFalse(
			condition: $this->sendsFor(
				fallback: $this->fallback(declared: [['moment' => 'status-changed']], sent: false),
				moment: 'status-changed',
				occurrence: 'st-2'
			)
		);
		$this->assertCount(expectedCount: 1, haystack: $this->sends);
	}//end testANoticeThatDidNotGoOutIsNotCounted()

	/**
	 * A send that did not go out says why in the log, with the moment and the reason.
	 *
	 * @return void
	 */
	public function testANoticeThatDidNotGoOutIsLogged(): void {
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$this->logger->expects($this->once())->method('info')->with(
			'Dossiq message moment: the instance text was not sent',
			['moment' => 'status-changed', 'reason' => 'no-address']
		);

		$this->sendsFor(
			fallback: $this->fallback(declared: [['moment' => 'status-changed']], sent: false),
			moment: 'status-changed',
			occurrence: 'st-2'
		);
	}//end testANoticeThatDidNotGoOutIsLogged()
}//end class
