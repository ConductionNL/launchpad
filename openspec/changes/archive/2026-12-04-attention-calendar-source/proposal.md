# Proposal: attention-calendar-source

## Why

A "Vandaag eerst" list can only show OpenRegister records. A start page that
says "uit Dossiq en je agenda" also wants a calendar item there, such as a
session to read a new work instruction at 15:30. The calendar widget already
reads the reader's calendars; the attention list cannot.

## What

A widget-declared attention source with `kind: "calendar"` reads the reader's
events through the calendar events endpoint of its own placement
(`/api/widgets/calendar/{placementId}/events`), so the placement's
`internalCalendars` / `externalIcsUrls` choose the calendars, as on a calendar
widget. The source picks events in a window (`from` / `to`, date tokens,
default `@now` to `@today+1d`) and, optionally, by a text in their title
(`titleContains`). Each event is a record: `recordTitle` / `recordReason` read
its fields (`{title}`, `{location}`, `{description}`), the "when" column reads
`start`, and a row links into the Calendar app (`action.path`).

Generic: nothing is named after a demo. KvK configures it on the registratie
"Vandaag eerst" placement (see the kvk seed).
