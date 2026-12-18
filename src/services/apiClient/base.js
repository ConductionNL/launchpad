/**
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { generateUrl } from '@nextcloud/router'

/** Root URL of the launchpad app, shared by every apiClient module. */
export const baseUrl = generateUrl('/apps/launchpad')
