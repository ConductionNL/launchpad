# kvk registratie start page counts the viewer's own balie appointments

## Why
Board kvk/LpStart reads "1 afspraak balie" and "Je hebt vandaag 1 afspraak aan de balie". Since
kvk-registratie-balie-figure the figure and the sentence count every balie appointment of the office today, and the
kvk example set now books nine (board kvk/LpTeamLead: "9 afspraken balie vandaag"), so Sanne's start page would read 9.

## What changes
Configuration only. In the kvk-boards seed's `registratie` title widget the "afspraak balie" figure and the summary
count `appointments` also filter on `assignee: @me`. Pipelinq's appointmentBooking carries `assignee` (the employee who
sees the customer); the kvk example set assigns Sanne's 11:00 Balie 2 booking to her. The team page's office-wide
figure is unchanged. No code; other seeds untouched.
