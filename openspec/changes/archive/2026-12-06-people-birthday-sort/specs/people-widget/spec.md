## ADDED Requirements

### Requirement: The people source can list the next birthdays
A people request with `sortBy: "birthday"` MUST list only the people whose birthdate the caller may see, ordered by
the days until their next birthday (today is 0), equal days by display name, and MUST page and count that list like
the other sorts.

#### Scenario: Birthdays on the Today page
- GIVEN Sanne's birthday is today, Kees's tomorrow and Fatima's in two days, and Anouk has no birthdate
- WHEN the Birthdays card asks for three people sorted by birthday
- THEN it lists Sanne, Kees, Fatima in that order
- AND Anouk is not listed

#### Scenario: A private birthdate
- GIVEN Sanne's birthdate is private
- WHEN Pieter's Birthdays card asks sorted by birthday
- THEN Sanne is not listed

### Requirement: The demo seed can give people a birthday that stays current
A seed MAY carry `birthdays: {offsets: {uid: days}, year}`. `demo:load` MUST write each existing user's profile
birthdate on the day that many days from the day it runs, in `year` (default 1985), and MUST skip a user that does
not exist.

#### Scenario: Sanne's birthday is today
- GIVEN the zuiddrecht seed's `birthdays.offsets.sanne` is 0
- WHEN `demo:load` runs
- THEN Sanne's birthdate falls on today's month and day
