<?php

/**
 * PeopleProfileProjector
 *
 * Builds the profile card of one person for the People widget: name,
 * email, avatar, groups and the standard account fields the viewer may
 * see. Split from PeopleWidgetService, which lists and pages the people.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use Exception;
use OCP\Accounts\IAccount;
use OCP\Accounts\IAccountManager;
use OCP\IURLGenerator;
use OCP\IUser;

/**
 * The profile card of one person, with only the fields the viewer may see
 * (REQ-PPL-004, REQ-PPL-005, REQ-PPL-007, REQ-PEX-004).
 *
 * @spec openspec/specs/people-widget/spec.md
 */
class PeopleProfileProjector {
	/**
	 * Avatar fetch resolution (REQ-PPL-007). The URL always points at the
	 * 128 px endpoint so it works for card, grid and list at retina densities.
	 *
	 * @var int
	 */
	public const AVATAR_SIZE_PX = 128;

	/**
	 * Standard `IAccountManager` properties projected into the profile, in
	 * display order.
	 *
	 * @var string[]
	 */
	private const STANDARD_PROPERTIES = [
		IAccountManager::PROPERTY_PHONE,
		IAccountManager::PROPERTY_ADDRESS,
		IAccountManager::PROPERTY_WEBSITE,
		IAccountManager::PROPERTY_TWITTER,
		IAccountManager::PROPERTY_FEDIVERSE,
		IAccountManager::PROPERTY_ORGANISATION,
		IAccountManager::PROPERTY_ROLE,
		IAccountManager::PROPERTY_HEADLINE,
		IAccountManager::PROPERTY_BIOGRAPHY,
		IAccountManager::PROPERTY_PRONOUNS,
		IAccountManager::PROPERTY_BIRTHDATE,
	];

	/**
	 * Constructor.
	 *
	 * @param IAccountManager      $accountManager       Nextcloud account / profile manager.
	 * @param IURLGenerator        $urlGenerator         Absolute-URL helper for avatars.
	 * @param AdminTemplateService $adminTemplateService Reads a user's group ids.
	 * @param ProfileFieldService  $profileFields        Decides which field scopes a viewer may see.
	 */
	public function __construct(
		private readonly IAccountManager $accountManager,
		private readonly IURLGenerator $urlGenerator,
		private readonly AdminTemplateService $adminTemplateService,
		private readonly ProfileFieldService $profileFields,
	) {
	}//end __construct()

	/**
	 * Days to a person's next birthday when the viewer may see their
	 * birthdate, else null.
	 *
	 * @param IUser       $user     The person.
	 * @param string|null $viewerId Who the birthdate is for.
	 *
	 * @return int|null Days until the next birthday, null when there is none to see.
	 *
	 * @spec openspec/changes/archive/2026-12-06-people-birthday-sort/specs/people-widget/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Birthdate is a stateless helper of pure date functions.
	 */
	public function daysToVisibleBirthday(IUser $user, ?string $viewerId): ?int {
		try {
			$account = $this->accountManager->getAccount(user: $user);
		} catch (Exception) {
			return null;
		}

		$value = $this->visibleValue(account: $account, property: IAccountManager::PROPERTY_BIRTHDATE, ownerId: $user->getUID(), viewerId: $viewerId);
		return Birthdate::daysToNext(birthdate: $value);
	}//end daysToVisibleBirthday()

	/**
	 * Project a single user to the response shape.
	 *
	 * @param IUser           $user     The user to project.
	 * @param ProfileAudience $audience Who the profile is for; without showBirthdays the
	 *                                  birthdate field is omitted unconditionally (REQ-PPL-005).
	 *
	 * @return array<string, mixed>
	 * @spec   openspec/changes/archive/2026-11-25-people-new-colleagues/specs/people-widget/spec.md#requirement-the-people-widget-can-list-new-colleagues-req-ppl-014
	 */
	public function buildUserProfile(IUser $user, ProfileAudience $audience): array {
		$uid = $user->getUID();

		$profile = [
			'uid' => $uid,
			'displayName' => $user->getDisplayName(),
			'avatarUrl' => $this->buildAvatarUrl(uid: $uid),
			'groups' => array_values(array: $this->adminTemplateService->getUserGroupIdsFor(userId: $uid)),
		];

		return array_merge($profile, self::emailField(user: $user), $this->buildAccountFields(user: $user, audience: $audience));
	}//end buildUserProfile()

	/**
	 * The user's email address as a profile field, or nothing when it is not set.
	 *
	 * @param IUser $user The user.
	 *
	 * @return array<string, string>
	 */
	private static function emailField(IUser $user): array {
		$email = $user->getEMailAddress();
		if (is_string(value: $email) === true && $email !== '') {
			return ['email' => $email];
		}

		return [];
	}//end emailField()

	/**
	 * Read the standard `IAccountManager` properties for a user, omitting
	 * empty values. Birthdate is normalised to ISO-8601.
	 *
	 * @param IUser           $user     The user.
	 * @param ProfileAudience $audience Who the fields are for; without showBirthdays the
	 *                                  birthdate property is skipped even if set.
	 *
	 * @return array<string, string>
	 */
	private function buildAccountFields(IUser $user, ProfileAudience $audience): array {
		try {
			$account = $this->accountManager->getAccount(user: $user);
		} catch (Exception $e) {
			return [];
		}

		$fields = [];
		foreach (self::shownProperties(showBirthdays: $audience->showBirthdays) as $property) {
			$value = $this->visibleValue(account: $account, property: $property, ownerId: $user->getUID(), viewerId: $audience->viewerId);
			$fields += self::accountField(property: $property, value: $value);
		}

		return $fields;
	}//end buildAccountFields()

	/**
	 * The standard properties to show, without the birthdate when
	 * birthdays are switched off.
	 *
	 * @param bool $showBirthdays Whether birthdates show.
	 *
	 * @return string[] The properties, in display order.
	 */
	private static function shownProperties(bool $showBirthdays): array {
		if ($showBirthdays === true) {
			return self::STANDARD_PROPERTIES;
		}

		return array_values(
			array: array_filter(
				array: self::STANDARD_PROPERTIES,
				callback: static fn (string $property): bool => $property !== IAccountManager::PROPERTY_BIRTHDATE
			)
		);
	}//end shownProperties()

	/**
	 * One account field for the profile: none for an empty value or an
	 * unparsable birthdate; the birthdate normalised to ISO.
	 *
	 * @param string      $property The account property.
	 * @param string|null $value    Its visible value, if any.
	 *
	 * @return array<string, string> The field, or `[]`.
	 */
	private static function accountField(string $property, ?string $value): array {
		if ($value === null || $value === '') {
			return [];
		}

		if ($property === IAccountManager::PROPERTY_BIRTHDATE) {
			return self::birthdateField(value: $value);
		}

		return [$property => $value];
	}//end accountField()

	/**
	 * The birthdate field, normalised to ISO; none when it cannot be parsed.
	 *
	 * @param string $value The stored birthdate.
	 *
	 * @return array<string, string> The field, or `[]`.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Birthdate is a stateless helper of pure date functions.
	 */
	private static function birthdateField(string $value): array {
		$iso = Birthdate::toIso(raw: $value);
		if ($iso === null) {
			return [];
		}

		return ['birthdate' => $iso];
	}//end birthdateField()

	/**
	 * A standard property's value when the viewer may see it (REQ-PEX-004:
	 * a private field shows to its owner only), else null.
	 *
	 * @param IAccount $account The owner's account.
	 * @param string $property The property name.
	 * @param string $ownerId The owner's user id.
	 * @param string|null $viewerId Who the value is for.
	 *
	 * @return string|null The value, or null when unreadable or hidden.
	 *
	 * @spec openspec/specs/people-widget/spec.md
	 */
	private function visibleValue(IAccount $account, string $property, string $ownerId, ?string $viewerId): ?string {
		try {
			$prop = $account->getProperty(property: $property);
		} catch (Exception) {
			return null;
		}

		if ($this->profileFields->scopeAllows(scope: $prop->getScope(), viewerId: $viewerId, ownerId: $ownerId) === false) {
			return null;
		}

		return $prop->getValue();
	}//end visibleValue()

	/**
	 * Build an absolute avatar URL pointing at the standard NC route.
	 *
	 * @param string $uid The user id.
	 *
	 * @return string Absolute URL to the 128 px avatar endpoint.
	 */
	private function buildAvatarUrl(string $uid): string {
		return $this->urlGenerator->linkToRouteAbsolute(
			routeName: 'core.avatar.getAvatar',
			arguments: [
				'userId' => $uid,
				'size' => self::AVATAR_SIZE_PX,
			]
		);
	}//end buildAvatarUrl()
}//end class
