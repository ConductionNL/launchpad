---
kind: spec
depends_on: []
chain: []
---

# Proposal: calendar-join-button

## Why

REVIEW-LAUNCHPAD item 67, gap T4 in the pixel audit of the demo showcases. The boards LpDemoDeLinden,
LpDemoVanDerBerg, LpDemoDeBron and LpDemoGemeenteDuin draw a Deelnemen button at the end of an online meeting's row in
the calendar card. Live, the row ends after its title and place: the events endpoint carries no address for an event,
and the calendar list in nextcloud-vue has nothing to draw.

## What changes

In `calendar-widget`:

- **Data model**: a normalised event gains `url` (`string | null`), the event's `URL` property when it is an http or
  https address.
- **REQ-CAL-021 (added)**: an event that carries an address shows a Join button (Deelnemen in Dutch) at the end of its
  row in the list layouts, as the boards draw it; the button opens the address in a new tab. An event without one, or
  with an address in another scheme, shows no button.

## Where it is built

- nextcloud-vue `CnCalendarWidget`: the button in the `list` and `start` agenda layouts, the `Join` string in every
  catalogue (base `main`, released, raised in launchpad).
- launchpad `CalendarWidgetService`: `url` on internal and external events.
- The showcase sandbox's demo events carry a Talk address on the online meeting.

## Out of scope

The month, week and grouped agenda views keep their rows as they are; no board draws a button there.
