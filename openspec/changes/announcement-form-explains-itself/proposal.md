# The announcement form explains itself

## Why
On cloud.conduction.nl (Ruben, 19 Dec 2026, "Nieuwe aankondiging"):
1. Publish stayed disabled without a reason: "Show until" was empty and its problem only shows once the field was
   touched.
2. "Confirm before" is optional but did not say so.
3. "Preview as" answered "No results" for everyone: it searched the dashboard share picker's directory, which applies
   the sharing limits, so an instance that restricts sharing offered nobody.

## What changes
- A new announcement starts with "Show until" 30 days ahead, so a title and a text are enough to publish.
- Whenever Publish (or Schedule) is disabled, the reason stands next to it ("Title is required", or the end-time
  problem), referenced from the button with `aria-describedby`.
- "Confirm before" reads "Confirm before (optional)".
- `GET /api/announcements/people?groups[]=&query=` lists up to 10 people the targeting reaches whose name or user id
  matches (everyone on the instance without target groups), for announcement authors only. "Preview as" uses it and
  lists people before anything is typed.

## Out of scope
Several categories per announcement (point 4 of the same feedback) changes the stored model, the follows and the widget
filter; it is a change of its own.
