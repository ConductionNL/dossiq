<?php

/**
 * Dossiq mail parties report, read from the report engine
 *
 * Renders OpenRegister's report template `mail-parties` for one case: as JSON
 * for the screen, or in one of the engine's export formats. The counting is the
 * engine's, over the case's `mailParty` objects, with the caller's read rights;
 * this class only binds the case and shapes the JSON for the screen.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\CaseDocuments
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/dossiq
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/woo-review-reports/spec.md#requirement-the-mail-parties-screen-and-exports-read-the-engine-req-wrr-007
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseDocuments;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\Dossiq\Kernel\Contracts\MailPartiesReportInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * The mail parties of one case, rendered by the engine.
 *
 * @spec openspec/specs/woo-review-reports/spec.md#requirement-the-mail-parties-screen-and-exports-read-the-engine-req-wrr-007
 *
 * @psalm-api Reached through MailPartiesReportInterface.
 */
class MailPartiesEngineReport implements MailPartiesReportInterface {

	/**
	 * The template's slug, and the register and schema that hold templates.
	 */
	private const TEMPLATE_SLUG = 'mail-parties';

	private const TEMPLATE_REGISTER = 'report-templates';

	/**
	 * The engine's services, resolved when a report is asked for.
	 */
	private const GENERATOR = 'OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator';

	private const PARAMETERS = 'OCA\OpenRegister\Search\Service\Reporting\ReportParameters';

	/**
	 * The template sections that list parties, and the name each row carries.
	 */
	private const LISTS = ['senders' => 'address', 'recipients' => 'address', 'domains' => 'domain'];

	/**
	 * Constructor.
	 *
	 * @param SettingsService    $settings  Gives OpenRegister's object service, to read the template.
	 * @param ContainerInterface $container Resolves the engine.
	 * @param LoggerInterface    $logger    Logs a render that failed.
	 */
	public function __construct(
		private readonly SettingsService $settings,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The figures of one case, shaped for the screen.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array{
	 *     mails: int,
	 *     unreadable: int,
	 *     senders: list<array{address: string, count: int}>,
	 *     recipients: list<array{address: string, count: int}>,
	 *     domains: list<array{domain: string, count: int}>
	 * }
	 *
	 * @throws RuntimeException When the engine or the template is not there.
	 *
	 * @spec openspec/specs/woo-review-reports/spec.md#requirement-the-mail-parties-screen-and-exports-read-the-engine-req-wrr-007
	 */
	#[Override]
	public function forCase(string $caseId): array {
		$document = json_decode($this->render(caseId: $caseId, format: 'json')['bytes'], true, 512, JSON_THROW_ON_ERROR);
		$sections = [];
		foreach ((array)($document['sections'] ?? []) as $section) {
			$sections[(string)($section['key'] ?? '')] = (array)($section['groups'] ?? []);
		}

		$report = [
			'mails'      => self::total(groups: ($sections['mails'] ?? [])),
			'unreadable' => self::total(groups: ($sections['unreadable'] ?? [])),
		];
		foreach (self::LISTS as $key => $name) {
			$report[$key] = self::rows(groups: ($sections[$key] ?? []), name: $name);
		}

		return $report;
	}//end forCase()

	/**
	 * The report of one case as a file written by the engine.
	 *
	 * @param string $caseId The case uuid.
	 * @param string $format One of EXPORT_FORMATS.
	 *
	 * @return array{mime: string, filename: string, bytes: string}
	 *
	 * @throws InvalidArgumentException When the format is not offered.
	 * @throws RuntimeException When the engine or the template is not there.
	 *
	 * @spec openspec/specs/woo-review-reports/spec.md#requirement-the-mail-parties-screen-and-exports-read-the-engine-req-wrr-007
	 */
	#[Override]
	public function export(string $caseId, string $format): array {
		if (in_array($format, self::EXPORT_FORMATS, true) === false) {
			throw new InvalidArgumentException('The mail parties report cannot be exported as ' . $format . '.');
		}

		return $this->render(caseId: $caseId, format: $format);
	}//end export()

	/**
	 * The single figure of a total section.
	 *
	 * @param array<int, mixed> $groups The section's groups.
	 *
	 * @return int
	 */
	private static function total(array $groups): int {
		return (int)($groups[0]['value'] ?? 0);
	}//end total()

	/**
	 * The named groups of a grouped section, highest count first, then by name.
	 *
	 * @param array<int, mixed> $groups The section's groups.
	 * @param string            $name   The key the name goes under.
	 *
	 * @return list<array<string, string|int>>
	 */
	private static function rows(array $groups, string $name): array {
		$rows = [];
		foreach ($groups as $group) {
			$key = (string)($group['key'] ?? '');
			if ($key !== '') {
				$rows[] = [$name => $key, 'count' => (int)($group['value'] ?? 0)];
			}
		}

		usort($rows, static fn (array $a, array $b): int => [$b['count'], $a[$name]] <=> [$a['count'], $b[$name]]);

		return $rows;
	}//end rows()

	/**
	 * Render the template for the case. The template counts without a date window,
	 * so the period only satisfies the engine's signature.
	 *
	 * @param string $caseId The case uuid.
	 * @param string $format The engine format.
	 *
	 * @return array{mime: string, filename: string, bytes: string}
	 *
	 * @throws Throwable When the engine or the template is not there, or the engine refused or failed.
	 */
	private function render(string $caseId, string $format): array {
		try {
			$bound = $this->engine(serviceId: self::PARAMETERS)->bind(template: $this->template(), values: ['case' => $caseId]);
			$today = (new DateTimeImmutable('today'))->format('Y-m-d');

			return $this->engine(serviceId: self::GENERATOR)->generate(template: $bound, period: new ReportPeriod(from: $today, to: $today), format: $format);
		} catch (Throwable $e) {
			$this->logger->warning(
				'[MailPartiesEngineReport] The report engine did not render the mail parties report',
				['exception' => $e, 'format' => $format]
			);
			throw $e;
		}
	}//end render()

	/**
	 * One of the engine's services.
	 *
	 * @param string $serviceId The class name.
	 *
	 * @return object
	 *
	 * @throws RuntimeException When OpenRegister does not offer it.
	 */
	private function engine(string $serviceId): object {
		if ($this->container->has($serviceId) === false) {
			throw new RuntimeException('The report engine of OpenRegister is not available.');
		}

		return $this->container->get($serviceId);
	}//end engine()

	/**
	 * The installed `mail-parties` template.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When OpenRegister or the template is not there.
	 */
	private function template(): array {
		$objects = $this->settings->getObjectService();
		if ($objects === null) {
			throw new RuntimeException('OpenRegister is not available.');
		}

		$found = $objects->setRegister(self::TEMPLATE_REGISTER)->setSchema(self::TEMPLATE_REGISTER)
			->findAll(config: ['limit' => 1, 'filters' => ['slug' => self::TEMPLATE_SLUG]], _rbac: false, _multitenancy: false);
		foreach ($found as $object) {
			return $object->getObject();
		}

		throw new RuntimeException('The mail-parties report template is not installed.');
	}//end template()
}//end class
