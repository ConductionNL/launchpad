<?php

/**
 * Registrations
 *
 * The services, listeners and middleware LaunchPad registers at bootstrap.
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

use OCA\LaunchPad\Listener\NavigationEntryListener;
use OCP\Navigation\Events\LoadAdditionalEntriesEvent;
use OCA\LaunchPad\Activity\DebounceHelper;
use OCA\LaunchPad\Controller\HealthController;
use OCA\LaunchPad\Dashboard\LinksWidget;
use OCA\LaunchPad\Dashboard\NewsWidget;
use OCA\LaunchPad\Controller\MetricsController;
use OCA\LaunchPad\Event\DashboardAudienceChangedEvent;
use OCA\LaunchPad\Event\DashboardChangedEvent;
use OCA\LaunchPad\Event\DashboardDeletedEvent;
use OCA\LaunchPad\Listener\CspListener;
use OCA\LaunchPad\Listener\DashboardDiscussionListener;
use OCA\LaunchPad\Listener\DashboardSharesListener;
use OCA\LaunchPad\Listener\GroupDeletedListener;
use OCA\LaunchPad\Listener\LocksListener;
use OCA\LaunchPad\Listener\MetadataValuesListener;
use OCA\LaunchPad\Listener\ProfileFieldsListener;
use OCA\LaunchPad\Listener\PublicSharesListener;
use OCA\LaunchPad\Listener\ReferenceCacheListener;
use OCA\LaunchPad\Reference\LaunchPadReferenceProvider;
use OCA\LaunchPad\Listener\ScreenLinksListener;
use OCA\LaunchPad\Listener\ReactionsListener;
use OCA\LaunchPad\Listener\TranslationsListener;
use OCA\LaunchPad\Listener\TreeListener;
use OCA\LaunchPad\Listener\LeaverHandoverListener;
use OCA\LaunchPad\Listener\StoreInstallsListener;
use OCA\LaunchPad\Listener\UserDeletedListener;
use OCA\LaunchPad\Listener\VersionsListener;
use OCA\LaunchPad\Listener\ViewAnalyticsListener;
use OCA\LaunchPad\Listener\WidgetPlacementsListener;
use OCA\LaunchPad\Listener\PublicStartRedirectListener;
use OCA\LaunchPad\Middleware\ApiContractMiddleware;
use OCA\LaunchPad\Middleware\EmbedTokenMiddleware;
use OCA\LaunchPad\Middleware\ParameterRangeMiddleware;
use OCA\LaunchPad\Middleware\RetryAfterMiddleware;
use OCA\LaunchPad\Notification\Notifier;
use OCA\LaunchPad\Search\LaunchPadSearchProvider;
use OCA\LaunchPad\Service\Connection\ConnectionReporter;
use OCA\LaunchPad\Service\ContractBindings;
use OCA\LaunchPad\Service\ImportService;
use OCA\LaunchPad\Service\PublicShareContext;
use OCA\LaunchPad\Service\StoreService;
use OCP\Accounts\UserUpdatedEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\AppFramework\Http\Events\BeforeLoginTemplateRenderedEvent;
use OCP\Group\Events\GroupDeletedEvent;
use OCP\Security\CSP\AddContentSecurityPolicyEvent;
use OCP\User\Events\BeforeUserDeletedEvent;
use OCP\User\Events\UserDeletedEvent;
use OCP\User\Events\UserLoggedInEvent;
use OCA\LaunchPad\Listener\McpToolProvidersListener;

/**
 * The registrations of the app, kept apart from the Application class so
 * that the bootstrap class stays small.
 *
 * @spec openspec/specs/dashboard-cascade-events/spec.md#requirement-req-csc-002-listener-registry-and-registration
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The bootstrap
 *                                                  legitimately wires
 *                                                  every event listener
 *                                                  in the cascade-events
 *                                                  registry (REQ-CSC-002),
 *                                                  which inflates the
 *                                                  coupling count beyond
 *                                                  the default threshold.
 */
class Registrations {

	/**
	 * Register services, event listeners, middleware and the other steps.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard-cascade-events/spec.md#requirement-req-csc-002-listener-registry-and-registration
	 */
	public function registerAll(IRegistrationContext $context): void {
		// The API contract (version header, deprecation of unversioned paths,
		// problem details). Registered first: Nextcloud runs afterController in
		// reverse order, so it sees the final response of every other middleware.
		$context->registerMiddleware(class: ApiContractMiddleware::class);
		// Embed tokens (embedded-analytics task 6): validated, and their scope
		// enforced, before any controller runs on a request that carries one.
		$context->registerMiddleware(class: EmbedTokenMiddleware::class);
		// REQ-PSHR-009: a throttled request (Nextcloud answers it before any
		// controller runs) still tells the client when to retry.
		$context->registerMiddleware(class: RetryAfterMiddleware::class);
		// Nextcloud range-checks every int parameter named `limit` (1..500) before
		// the controller runs; out of range is a 400, not a bare 500 page.
		$context->registerMiddleware(class: ParameterRangeMiddleware::class);

		(new ContractBindings())->register(context: $context);
		$this->registerUserLifecycle(context: $context);
		$this->registerSharedServices(context: $context);
		$this->registerCascadeListeners(context: $context);
		$this->registerIntegrations(context: $context);

		// Observability (ADR-040): re-point the unchanged /api/health and
		// /api/metrics routes at thin subclasses of the OpenRegister AppHost
		// generic controllers, which render the declarative observability block
		// of src/manifest.json. The factories below are lazy — they reference
		// no OCA\OpenRegister\… symbol until a request resolves the controller,
		// so a disabled/absent OpenRegister never fatals NC bootstrap (the route
		// then surfaces the degraded OR-unavailable state instead). $appId is the
		// runtime app id `launchpad`; the engine reads the manifest under it and
		// emits the launchpad_ Prometheus prefix, preserving the contract.
		$this->registerObservability(context: $context);

		// Store plane (ADR-080). Same laziness as above: the discovery client is
		// resolved through self::optional(), so an instance without OpenRegister
		// gets a store that reports `not_configured` rather than a fatal.
		$this->registerStore(context: $context);

		$this->registerMcpToolProvider(context: $context);
	}//end registerAll()


	/**
	 * Announce this app's MCP tool provider to OpenRegister.
	 *
	 * OpenRegister dispatches RegisterMcpToolProvidersEvent when it builds its
	 * tool catalogue; the listener registers the provider on it. The event class
	 * is only named, never autoloaded, so an instance without OpenRegister boots
	 * as before and the listener never runs.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/mcp-tool-surface/specs/mcp-tools/spec.md
	 */
	private function registerMcpToolProvider(IRegistrationContext $context): void {
		$context->registerEventListener(
			event: 'OCA\\OpenRegister\\Mcp\\RegisterMcpToolProvidersEvent',
			listener: McpToolProvidersListener::class
		);
	}//end registerMcpToolProvider()

	/**
	 * Register the notifier and the user-deletion cascade listener.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerUserLifecycle(IRegistrationContext $context): void {
		// Render `dashboard_shared` and `dashboard_ownership_transferred`
		// notifications via our INotifier. REQ-SHARE-011.
		$context->registerNotifierService(notifierClass: Notifier::class);

		// Cascade share cleanup + admin-retention transfer on user deletion.
		// Also fires the role-assignment cleanup. REQ-SHARE-012,
		// REQ-SHARE-013, REQ-ROLE-010. The same listener also satisfies the
		// owned-dashboard enumeration mandated by REQ-CSC-004 — every owned
		// dashboard is routed through the deletion path that dispatches
		// DashboardDeletedEvent below, triggering the full cascade stack.
		$context->registerEventListener(
			event: UserDeletedEvent::class,
			listener: UserDeletedListener::class
		);

		// REQ-SHARE-016: before the account goes, hand the leaver's dashboards
		// to their manager or the person the administrator named.
		$context->registerEventListener(
			event: BeforeUserDeletedEvent::class,
			listener: LeaverHandoverListener::class
		);

		// Custom profile fields (REQ-PEX-001, REQ-PEX-004): LDAP sync and the
		// standard-field mirror on sign-in and profile edits; values go with
		// the user.
		$context->registerEventListener(
			event: UserLoggedInEvent::class,
			listener: ProfileFieldsListener::class
		);
		$context->registerEventListener(
			event: UserUpdatedEvent::class,
			listener: ProfileFieldsListener::class
		);
		$context->registerEventListener(
			event: UserDeletedEvent::class,
			listener: ProfileFieldsListener::class
		);

		// REQ-DASH-041: the app menu entry, left out for a portal-only user.
		$context->registerEventListener(
			event: LoadAdditionalEntriesEvent::class,
			listener: NavigationEntryListener::class
		);
	}//end registerUserLifecycle()

	/**
	 * Register the request- and instance-scoped shared services.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerSharedServices(IRegistrationContext $context): void {
		// REQ-ACT-007/REQ-ACT-008: register DebounceHelper as a shared
		// singleton and inject the distributed cache. The PHP singleton
		// alone only lives for one request (PHP-FPM rebuilds the DI
		// container every request); it is the shared *distributed cache*
		// — not the singleton — that makes the 900-second debounce
		// guarantee hold across requests and workers when APCu is
		// absent. ActivityPublisher autowires from the app namespace —
		// no explicit binding needed (referenced here in this docblock
		// for the cross-capability discoverability contract:
		// {@see ActivityPublisher}).
		$context->registerService(
			name: DebounceHelper::class,
			factory: static fn (\Psr\Container\ContainerInterface $c): DebounceHelper => new DebounceHelper(
				cache: $c->get(\OCP\ICacheFactory::class)->createDistributed('launchpad_activity_debounce')
			),
			shared: true
		);

		// Task-7 of dashboard-public-share — request-scoped bearer marker
		// shared across the entire request so mutation services can
		// assert read-only context without middleware plumbing.
		$context->registerService(
			name: PublicShareContext::class,
			factory: static fn (): PublicShareContext => new PublicShareContext(),
			shared: true
		);
	}//end registerSharedServices()

	/**
	 * Register the group- and dashboard-deletion cascade listeners.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerCascadeListeners(IRegistrationContext $context): void {
		foreach (self::cascadeListeners() as [$event, $listener]) {
			$context->registerEventListener(event: $event, listener: $listener);
		}
	}//end registerCascadeListeners()

	/**
	 * The event/listener pairs of the group- and dashboard-deletion cascade.
	 *
	 * Role-assignment cascade on group deletion (REQ-ROLE-011, REQ-CSC-005).
	 * DashboardDeletedEvent listener registry (REQ-CSC-002): each listener owns
	 * one dependent table (TreeListener: recursive child dispatch), so a new
	 * listener is one more pair below. StoreInstallsListener forgets a deleted
	 * dashboard's marketplace install (REQ-STORE-011). The discussion object of a
	 * shared dashboard follows its audience and goes with the dashboard
	 * (openregister-leaf-integrations).
	 *
	 * @return array<int, array{0: class-string, 1: class-string}> Event and listener class pairs, in registration order.
	 *
	 * @spec openspec/specs/dashboard-cascade-events/spec.md#requirement-req-csc-002-listener-registry-and-registration
	 */
	public static function cascadeListeners(): array {
		return [
			[GroupDeletedEvent::class, GroupDeletedListener::class],
			[DashboardDeletedEvent::class, WidgetPlacementsListener::class],
			[DashboardDeletedEvent::class, ReactionsListener::class],
			[DashboardDeletedEvent::class, LocksListener::class],
			[DashboardDeletedEvent::class, StoreInstallsListener::class],
			[DashboardDeletedEvent::class, VersionsListener::class],
			[DashboardDeletedEvent::class, PublicSharesListener::class],
			[DashboardDeletedEvent::class, DashboardSharesListener::class],
			[DashboardDeletedEvent::class, ScreenLinksListener::class],
			[DashboardDeletedEvent::class, MetadataValuesListener::class],
			[DashboardDeletedEvent::class, TranslationsListener::class],
			[DashboardDeletedEvent::class, ViewAnalyticsListener::class],
			[DashboardDeletedEvent::class, TreeListener::class],
			[DashboardDeletedEvent::class, DashboardDiscussionListener::class],
			[DashboardAudienceChangedEvent::class, DashboardDiscussionListener::class],
		];
	}//end cascadeListeners()

	/**
	 * Register the Nextcloud-surface integrations — unified search and the
	 * content-security-policy contribution, and the dashboard reference provider.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
	 */
	private function registerIntegrations(IRegistrationContext $context): void {
		// Surface dashboards, widget content, and metadata values in
		// Nextcloud's unified search (Ctrl+K). REQ-SRCH-001.
		$context->registerSearchProvider(class: LaunchPadSearchProvider::class);
		$this->registerReferences(context: $context);

		// The user's news feeds and links on Nextcloud's own dashboard
		// (REQ-NEWS-001, REQ-LNKS-001).
		$context->registerDashboardWidget(widgetClass: NewsWidget::class);
		$context->registerDashboardWidget(widgetClass: LinksWidget::class);

		// `iframe` widget — contribute the admin allow-listed embed hosts
		// to LaunchPad's own `frame-src` CSP directive so the instance CSP
		// never blocks an otherwise-permitted embed (REQ-IFRAME-003).
		$context->registerEventListener(
			event: AddContentSecurityPolicyEvent::class,
			listener: CspListener::class
		);

		// Sharing-public-start-page REQ-PSP-002: a signed-out visitor on the
		// plain login page goes to the public start page when it is on.
		$context->registerEventListener(
			event: BeforeLoginTemplateRenderedEvent::class,
			listener: PublicStartRedirectListener::class
		);
	}//end registerIntegrations()

	/**
	 * Dashboard links resolve to reference cards, and the Smart Picker entry
	 * searches the unified search provider; a dashboard's cards are dropped
	 * when it is saved, shared differently or deleted.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
	 */
	private function registerReferences(IRegistrationContext $context): void {
		$context->registerReferenceProvider(class: LaunchPadReferenceProvider::class);
		foreach ([DashboardChangedEvent::class, DashboardAudienceChangedEvent::class, DashboardDeletedEvent::class] as $event) {
			$context->registerEventListener(event: $event, listener: ReferenceCacheListener::class);
		}
	}//end registerReferences()

	/**
	 * Wire the store service (ADR-080).
	 *
	 * `GenericStoreService` is OpenRegister's, and OpenRegister is optional:
	 * LaunchPad declares no `<app>` dependency on it, so it can be absent or
	 * disabled. The class is named as a STRING and resolved through
	 * {@see self::optional()}, so nothing touches an `OCA\OpenRegister\…`
	 * symbol at registration time and a missing engine degrades the store to
	 * `not_configured` instead of fatalling NC bootstrap.
	 *
	 * `StoreController` is NOT registered here. Declaring the class is already
	 * what stops the engine aliasing its own `GenericStoreController` at that
	 * name, and its remaining collaborators resolve by type.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/store-plane-dashboard-sharing/specs/dashboard-store/spec.md#requirement-req-store-002-an-absent-openregister-must-degrade-never-fatal
	 * @spec openspec/changes/adopt-connection-registry/specs/app-connections/spec.md#requirement-req-lp-conn-002-a-registry-settings-save-asks-integriq-to-look-again
	 */
	private function registerStore(IRegistrationContext $context): void {
		$context->registerService(
			StoreService::class,
			// @psalm-suppress UnusedClosureParam,TooManyArguments
			static function (\Psr\Container\ContainerInterface $c): StoreService {
				return new StoreService(
					discovery: self::optional(
						container: $c,
						id: 'OCA\\OpenRegister\\AppHost\\Service\\GenericStoreService'
					),
					importService: $c->get(ImportService::class),
					appConfig: $c->get(\OCP\IAppConfig::class),
					logger: $c->get(\Psr\Log\LoggerInterface::class),
					// Adopt-connection-registry: without it a registry save would
					// never ask integriq to look again and no search would report.
					// The argument is optional, so leaving it out is a silent no-op.
					connectionReporter: $c->get(ConnectionReporter::class)
				);
			}
		);
	}//end registerStore()

	/**
	 * Wire the AppHost observability controllers (ADR-040).
	 *
	 * Aliases the unchanged `health#index` / `metrics#index` route targets at
	 * the OpenRegister AppHost generic controllers, per the documented leaf
	 * adoption pattern (docs/Technical/declarative-observability.md). The
	 * controller's `$appName` resolves to this leaf's app id, so the engine
	 * loads `src/manifest.json`'s `observability` block under `launchpad` and
	 * renders the `launchpad_`-prefixed Prometheus output. The generic
	 * controllers own the auth posture: health is public (`#[PublicPage]`),
	 * metrics admin-only.
	 *
	 * LaunchPad keeps its own bespoke Dashboard/Preferences/Settings/
	 * AdminSettings boilerplate — entangled with the dashboard lifecycle,
	 * permission matrix and DoS-guarded preferences (see
	 * openspec/changes/adopt-apphost/design.md). The aliases are class-string
	 * registrations, so a disabled/absent OpenRegister never fatals NC
	 * bootstrap; the first request to an aliased route surfaces the degraded
	 * OR-unavailable state instead.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerObservability(IRegistrationContext $context): void {
		// Health controller. The generic class is referenced only as a string
		// and instantiated inside the closure, so no OCA\OpenRegister symbol is
		// touched until a request resolves the controller — keeping NC bootstrap
		// fatal-free when OpenRegister is disabled/absent. $appName is pinned to
		// this leaf's runtime app id (`launchpad`) so the engine loads the right
		// manifest and emits the `launchpad_` prefix, exactly as before adoption.
		$context->registerService(
			HealthController::class,
			// @psalm-suppress UnusedClosureParam,TooManyArguments
			static function (\Psr\Container\ContainerInterface $c): HealthController {
				return new HealthController(
					appName: Application::APP_ID,
					request: $c->get(\OCP\IRequest::class),
					manifestLoader: self::optional(container: $c, id: 'OCA\\OpenRegister\\AppHost\\Observability\\ManifestLoader'),
					executor: self::optional(container: $c, id: 'OCA\\OpenRegister\\AppHost\\Observability\\HealthCheckExecutor')
				);
			}
		);

		// Metrics controller (admin-only — it omits #[NoAdminRequired]).
		$context->registerService(
			MetricsController::class,
			// @psalm-suppress UnusedClosureParam,TooManyArguments
			static function (\Psr\Container\ContainerInterface $c): MetricsController {
				return new MetricsController(
					appName: Application::APP_ID,
					request: $c->get(\OCP\IRequest::class),
					manifestLoader: self::optional(container: $c, id: 'OCA\\OpenRegister\\AppHost\\Observability\\ManifestLoader'),
					engine: self::optional(container: $c, id: 'OCA\\OpenRegister\\AppHost\\Observability\\MetricsEngine')
				);
			}
		);
	}//end registerObservability()

	/**
	 * Resolve an OpenRegister collaborator, or null when it is unavailable.
	 *
	 * The class names are passed as STRINGS and the failure is swallowed, so
	 * nothing here touches an `OCA\OpenRegister\…` symbol at load time and an
	 * absent OpenRegister yields a degraded endpoint rather than an exception.
	 *
	 * This is the second half of the fix for a real outage mode: the controllers
	 * used to EXTEND the OpenRegister generic controllers, and Nextcloud's router
	 * reflects every controller class while scanning attribute routes — so a
	 * missing parent class was a fatal during route matching that made every
	 * route in this app return 500. Lazy DI cannot make an `extends` lazy, which
	 * is why the controllers now inherit from OCP's Controller and take these as
	 * nullable, untyped collaborators.
	 *
	 * @param \Psr\Container\ContainerInterface $container The DI container.
	 * @param string $id Fully-qualified class name.
	 *
	 * @return object|null The service, or null when it cannot be resolved.
	 */
	private static function optional(\Psr\Container\ContainerInterface $container, string $id): ?object {
		try {
			$service = $container->get($id);
			if (is_object($service) === true) {
				return $service;
			}

			return null;
		} catch (\Throwable) {
			return null;
		}
	}//end optional()
}//end class
