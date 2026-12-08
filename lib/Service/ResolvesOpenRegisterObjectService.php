<?php

/**
 * ResolvesOpenRegisterObjectService
 *
 * Looks up OpenRegister's object service by name at call time, for the
 * classes that read or write OpenRegister objects without importing it.
 *
 * @category Service
 * @package  OCA\LaunchPad\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/specs/dashboards-and-who-may-see-them/spec.md#requirement-req-dwms-003-reports-the-product-ships
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use Throwable;

/**
 * The first of the class's OBJECT_SERVICE (the concrete class, which
 * OpenRegister does not bind but Nextcloud autowires) and
 * OBJECT_SERVICE_CONTRACT (the interface, only when an app bound it) that the
 * container can give. Using classes hold a `$container`
 * (Psr\Container\ContainerInterface) and both constants.
 *
 * @category Service
 * @package  OCA\LaunchPad\Service
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 */
trait ResolvesOpenRegisterObjectService {

	/**
	 * The object service, or null without OpenRegister.
	 *
	 * @return object|null
	 *
	 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/specs/dashboards-and-who-may-see-them/spec.md#requirement-req-dwms-003-reports-the-product-ships
	 */
	private function service(): ?object {
		foreach ([self::OBJECT_SERVICE, self::OBJECT_SERVICE_CONTRACT] as $name) {
			try {
				if ($this->container->has($name) === false) {
					continue;
				}

				$service = $this->container->get($name);
			} catch (Throwable) {
				continue;
			}

			if (is_object($service) === true) {
				return $service;
			}
		}

		return null;
	}//end service()
}//end trait
