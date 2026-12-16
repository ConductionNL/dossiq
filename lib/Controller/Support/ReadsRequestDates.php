<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Controller
 * @package   OCA\Dossiq\Controller\Support
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/specs/termijn-pause-extension/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\Dossiq\Kernel\Contracts\CaseDateNormaliserInterface;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Reading an optional date a request posts, and answering one that cannot be read with a 400.
 *
 * The using class also uses {@see ReadsJsonRequests} for `badRequest()`.
 *
 * @spec openspec/specs/termijn-pause-extension/spec.md
 */
trait ReadsRequestDates {
	/**
	 * A posted date-time, parsed; null when the request sent none, a 400 when it cannot be read.
	 *
	 * @param CaseDateNormaliserInterface $dates The one date write path.
	 * @param string                      $value The posted value, empty when absent.
	 * @param string                      $field The request field, named in the refusal.
	 *
	 * @return DateTimeImmutable|JSONResponse|null
	 *
	 * @spec openspec/specs/termijn-pause-extension/spec.md
	 */
	private function optionalRequestDate(CaseDateNormaliserInterface $dates, string $value, string $field): DateTimeImmutable|JSONResponse|null {
		if ($value === '') {
			return null;
		}

		try {
			return $dates->parse($value, $field);
		} catch (InvalidArgumentException $e) {
			return $this->badRequest(msg: $e->getMessage());
		}
	}//end optionalRequestDate()

	/**
	 * A posted calendar date as `Y-m-d`; empty when the request sent none, a 400 when it cannot be read.
	 *
	 * @param CaseDateNormaliserInterface $dates The one date write path.
	 * @param string                      $value The posted value, empty when absent.
	 * @param string                      $field The request field, named in the refusal.
	 *
	 * @return string|JSONResponse
	 *
	 * @spec openspec/specs/termijn-pause-extension/spec.md
	 */
	private function optionalRequestCalendarDate(CaseDateNormaliserInterface $dates, string $value, string $field): string|JSONResponse {
		if ($value === '') {
			return $value;
		}

		try {
			return $dates->toCalendarDate($value, $field);
		} catch (InvalidArgumentException $e) {
			return $this->badRequest(msg: $e->getMessage());
		}
	}//end optionalRequestCalendarDate()
}//end trait
