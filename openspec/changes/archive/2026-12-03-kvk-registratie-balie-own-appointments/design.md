# Design

`@me` is already resolved by `resolveToken` (tileCount.js) for title figures and summary counts, as the "zaken op
mijn naam" figure uses it. Pipelinq's `appointmentBooking.assignee` (register.d/99-zz-appointment-board.json) holds a
Nextcloud uid, so the register filter `assignee=<uid>` selects the viewer's bookings. This supersedes the "no
per-employee field" decision in kvk-registratie-balie-figure.
