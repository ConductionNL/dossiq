<?php

/**
 * Dossiq Mock Berichtenbox Adapter.
 *
 * Local mock adapter used for development and testing that simulates
 * Berichtenbox message sending and read status without external calls.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\BerichtenboxAdapter
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/berichtenbox-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\BerichtenboxAdapter;

use DateTime;
use Override;
use Psr\Log\LoggerInterface;

/**
 * Mock Berichtenbox adapter for development and testing.
 *
 * Simulates message sending and read status without external API calls.
 *
 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
 */
class MockAdapter implements BerichtenboxAdapterInterface {
	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Simulate sending a Berichtenbox message.
	 *
	 * @param string $bsn Citizen BSN.
	 * @param string $subject Message subject.
	 * @param string $body Plain text body.
	 * @param string $typeCode Bericht type code.
	 * @param array{attachment?: string|null, category?: string, caseRef?: string} $options `attachment` is the optional content (base64);
	 *        the mock keeps no opt-out list, so `category` and `caseRef` are ignored.
	 *
	 * @return array<string, string> Mock send result with a generated messageId.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[Override]
	public function sendMessage(
		string $bsn,
		string $subject,
		string $body,
		string $typeCode,
		array $options = [],
	): array {
		return $this->simulatedSend(
			maskedBsn: substr($bsn, 0, 4) . '*****',
			letter: ['subject' => $subject, 'typeCode' => $typeCode, 'hasAttachment' => ($options['attachment'] ?? null) !== null]
		);
	}//end sendMessage()

	/**
	 * Log a simulated send under a fresh message id and answer as a sent message.
	 *
	 * @param string                                                        $maskedBsn The BSN with all but its first four digits masked.
	 * @param array{subject: string, typeCode: string, hasAttachment: bool} $letter    What the log names of the letter.
	 *
	 * @return array<string, string> Mock send result with a generated messageId.
	 */
	private function simulatedSend(string $maskedBsn, array $letter): array {
		$messageId = 'mock-' . bin2hex(random_bytes(8));

		$this->logger->info(
			'MockBerichtenbox: Message sent',
			[
				'messageId' => $messageId,
				'bsn' => $maskedBsn,
				'subject' => $letter['subject'],
				'typeCode' => $letter['typeCode'],
				'hasAttachment' => $letter['hasAttachment'],
			]
		);

		return [
			'messageId' => $messageId,
			'status' => 'sent',
			'sentAt' => (new DateTime())->format('c'),
		];
	}//end simulatedSend()
}//end class
