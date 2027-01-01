<?php

/**
 * Application
 *
 * Main application bootstrap class for LaunchPad.
 *
 * @category  AppInfo
 * @package   OCA\LaunchPad\AppInfo
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\LaunchPad\AppInfo;

use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Application bootstrap; the registrations live in {@see Registrations}.
 */
class Application extends App implements IBootstrap {
	public const APP_ID = 'launchpad';

	/**
	 * Constructor
	 *
	 * @param array $urlParams The URL parameters.
	 */
	public function __construct(array $urlParams = []) {
		parent::__construct(appName: self::APP_ID, urlParams: $urlParams);
	}//end __construct()

	/**
	 * Register services, event listeners, etc.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	#[\Override]
	public function register(IRegistrationContext $context): void {
		(new Registrations())->registerAll(context: $context);
	}//end register()

	/**
	 * App initialization after all apps are registered.
	 *
	 * @param IBootContext $context The boot context (unused; required by IBootstrap).
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 *      `IBootstrap::boot()` mandates the `IBootContext $context`
	 *      parameter. This boot step only installs a process-level libxml
	 *      entity loader, which needs nothing from the context, but the
	 *      parameter cannot be dropped without breaking the interface.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Nextcloud registers a page stylesheet only through the static OCP\Util::addStyle.
	 */
	#[\Override]
	public function boot(IBootContext $context): void {
		// C2: block all external XML entity resolution at the process level.
		// LIBXML_NOENT in simplexml_load_string / DOMDocument::loadXML does
		// NOT disable entity substitution — it enables it. The only reliable
		// defence is to install a null entity loader here at boot time. This
		// is safe because Nextcloud itself does not rely on external XML
		// entities in its own code.
		if (function_exists('libxml_set_external_entity_loader') === true) {
			// @psalm-suppress UnusedFunctionCall
			libxml_set_external_entity_loader(static fn (): null => null);
		}

		// App initialization after all apps are registered.
		\OCP\Util::addStyle(application: self::APP_ID, file: 'launchpad');

		// The dashboard view-analytics jobs (REQ-ANLT-003 design D2 +
		// REQ-ANLT-009) and the external-feed refresh job (REQ-FRJ-002) are
		// registered once via the RegisterBackgroundJobs repair step (install +
		// post-migration), NOT on every request. Registering them here issued a
		// JobList::has() SELECT against oc_jobs on each web request and tripped
		// Nextcloud's "dirty table reads" diagnostic.
	}//end boot()
}//end class
