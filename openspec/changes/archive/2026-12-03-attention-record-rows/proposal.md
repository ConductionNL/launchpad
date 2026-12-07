# Attention list rows from records of several apps, in time order

## Why
Board kvk/LpStart draws "Vandaag eerst" as four rows from several apps: today's counter appointment at 11:00, a
callback that is due today ("vandaag"), a case termijn later this week (3 dec). The attention widget today mixes in the
apps' own declarations ("Zaken over de termijn", "Tickets over de termijn"), names every row by the record's `title`
(an appointment has none), reads one `whenField` for every source, links every row to `<action path>/<id>` (an
appointment has no page of its own) and ranks rows by severity, not by time.

## What changes
Generic options on the attention widget, each off by default, so every existing placement renders as before:
- `content.appSources: false`: only the widget's own `content.sources` count; the apps' declarations are left out.
- `content.order: "when"`: rows in the order of their "when" date, undated rows last in their ranked order.
- per source `recordTitle`: a template (as `recordReason`) that names each record's row.
- per source `whenField` and `whenPrecision: "day"`: the date the row's "when" column reads, and "today"/day-and-month
  instead of a time.
- per source `recordPath`: a link template inside the app (`/clients/{customerId}`), used when every field it names
  has a value.

The kvk registratie start page (kvk example set seed only) sets them: Pipelinq appointments today, Pipelinq callback
questions due today, Dossiq termijnen this week. No other seed changes.
