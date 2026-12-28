<?php

/**
 * CaseMailConnectedListener refusal and shape tests.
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
 * @spec openspec/specs/case-email-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\ObjectSchemaSlugResolverInterface;
use OCA\Dossiq\Listener\CaseMailConnectedListener;
use OCA\Dossiq\Service\Email\ConnectedMailFiling;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A mail that is not filed is logged with its reason; an entity whose mail is not a list connects none.
 */
#[CoversClass(\OCA\Dossiq\Listener\CaseMailConnectedListener::class)]
class CaseMailConnectedListenerCoverageTest extends TestCase {

	/**
	 * A mail the filing refuses is logged at info with the case, the mail and the reason.
	 *
	 * @return void
	 */
	public function testARefusedFilingIsLoggedWithItsReason(): void {
		$resolver = $this->createMock(originalClassName: ObjectSchemaSlugResolverInterface::class);
		$resolver->method('resolveFromPayload')->willReturn('case');
		$filing = $this->createMock(originalClassName: ConnectedMailFiling::class);
		$filing->expects($this->once())->method('fileOnCase')->with('case-1', '7/42', 'behandelaar')
			->willReturn(['filed' => false, 'files' => 0, 'reason' => 'mail-not-found']);
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('behandelaar');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with(
			'Dossiq: a connected mail was not filed on its case',
			['case' => 'case-1', 'mail' => '7/42', 'reason' => 'mail-not-found']
		);
		$logger->expects($this->never())->method('warning');

		$old = new ObjectEntity();
		$old->setUuid('case-1');
		$old->setMail([]);
		$new = new ObjectEntity();
		$new->setUuid('case-1');
		$new->setObject(['title' => 'Vergunning']);
		$new->setMail(['7/42']);

		(new CaseMailConnectedListener(slugResolver: $resolver, filing: $filing, userSession: $session, logger: $logger))
			->handle(event: new ObjectUpdatedEvent($new, $old));
	}//end testARefusedFilingIsLoggedWithItsReason()

	/**
	 * Mail that is not a list connects nothing; scalars are kept once, as strings.
	 *
	 * @return void
	 */
	public function testMailIdsOfOddShapes(): void {
		$text = new class {
			/**
			 * Mail stored as text.
			 *
			 * @return string The mail.
			 */
			public function getMail(): string {
				return '7/42';
			}
		};
		$mixed = new class {
			/**
			 * Mail with duplicates and a non-scalar.
			 *
			 * @return array<int, mixed> The mail.
			 */
			public function getMail(): array {
				return [7, '7', ['nested'], '8/1'];
			}
		};

		self::assertSame(expected: [], actual: CaseMailConnectedListener::mailIds(entity: $text));
		self::assertSame(expected: ['7', '8/1'], actual: CaseMailConnectedListener::mailIds(entity: $mixed));
		self::assertSame(expected: [], actual: CaseMailConnectedListener::mailIds(entity: new \stdClass()));
	}//end testMailIdsOfOddShapes()
}//end class
