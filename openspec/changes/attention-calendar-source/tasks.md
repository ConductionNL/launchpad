# Tasks: attention-calendar-source

- [x] 1.1 `widgetSource` accepts `kind: "calendar"` (`src/services/attentionFeed.js`)
- [x] 1.2 `checkSource` counts a calendar source from the placement's events endpoint
- [x] 1.3 `AttentionWidget` passes its placement id to the feed
- [x] 1.4 Tests (`src/services/__tests__/attentionFeed.spec.js`)
- [x] 2.1 kvk registratie "Vandaag eerst": `internalCalendars: ["personal"]` and a calendar source for "Werkinstructie" events
- [x] 2.2 Live: kvk LpStart Vandaag eerst shows the 15:30 row (runner measurement)
  - live-launchpad-1, 4 Dec 2026 (NC 34.0.6 + PostgreSQL 16 + Redis, php -S; launchpad development 3b397290, OR main adf4bf5d):
    kvk-boards loaded, Sanne's personal calendar holds "Werkinstructie UBO-registratie" 15:30-16:00 and "Teamoverleg" 11:30 (Europe/Amsterdam).
    Sanne's Vandaag eerst shows one row "15:30 Werkinstructie UBO-registratie lezen / Nieuwe werkinstructie voor de UBO-controle",
    linking to /apps/calendar; Teamoverleg is left out (titleContains). Dossiq and Pipelinq are not installed here, so the list
    also says "Niet kunnen nakijken: Dossiq, Pipelinq" (sandbox).
  - Found in English: the row read "03:30 PM" over two lines while the calendar widget beside it reads "15:30"; the when
    column now uses 24 hours (hourCycle h23), as the calendar widget does.
