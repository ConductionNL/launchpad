## ADDED Requirements

### Requirement: A news card can name its author in the meta line

The reader payload SHALL carry `authorName`, the author's display name, or null when the author is unset or the
account no longer exists. With `content.cardMetaAuthor` the announcements widget SHALL show a meta line "day · author"
under every card, with or without a picture band. Without it the widget SHALL show the day only, and only under a card
without a picture band.

#### Scenario: Default shows the day only

- **GIVEN** a cards placement with `cardMedia: false` and no `cardMetaAuthor`
- **WHEN** an item written by Iris Brouwer renders
- **THEN** its meta line shows the day without the author

#### Scenario: The option adds the author, also under a picture band

- **GIVEN** a cards placement with `cardMetaAuthor: true`
- **WHEN** an item published today by Iris Brouwer renders
- **THEN** its meta line reads "vandaag · Iris Brouwer"
- **AND** an item without an author name shows the day only

### Requirement: Yesterday can read with its time

With `content.yesterdayWithTime` the widget SHALL name an item published the day before today as the locale's word for
yesterday followed by the time. Without it, yesterday SHALL read as its weekday, as before.

#### Scenario: Yesterday with the time

- **GIVEN** a placement with `yesterdayWithTime: true` and the nl-NL locale
- **WHEN** an item was published yesterday at 17:20
- **THEN** its day reads "gisteren 17:20"

#### Scenario: Default keeps the weekday

- **GIVEN** a placement without `yesterdayWithTime`
- **WHEN** an item was published yesterday, a Sunday
- **THEN** its day reads "zondag"

### Requirement: A seeded announcement can carry its publication time

A demo seed announcement with `publishedDaysAgo` of 1 or more SHALL be published at `publishedAtTime` (HH:MM) on that
day, in `timezone` when it names a valid zone, else in the server's zone. Today and an invalid time SHALL keep the
current time.

#### Scenario: Yesterday at 17:20 Amsterdam time

- **GIVEN** a seed announcement with `publishedDaysAgo: 1`, `publishedAtTime: "17:20"`, `timezone: "Europe/Amsterdam"`
- **WHEN** the seed runs
- **THEN** the announcement is published yesterday at 17:20 Europe/Amsterdam
