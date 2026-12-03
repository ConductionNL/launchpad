# The kvk Dashboard's sentence counts the reader's desk appointments, as its board

## Why
Board kvk/Dashboard (Sanne Verhoeven): "Vandaag staan er 7 zaken op jouw naam, 1 afspraak aan de balie en 2 termijnen
lopen deze week af." The seed's sentence counted the reader's open KCC tickets instead, so live (report
20261203-1134) read "..., 3 vragen van het KCC en 2 termijnen lopen deze week af."

## What changes
Configuration of the kvk demo seed only: the Dashboard header's summary count `questions` (pipelinq tickets) becomes
`appointments`, the reader's desk appointments today (pipelinq appointmentBooking, assignee @me, startAt today,
status confirmed / pending-deposit / completed: the same count the Vandaag page's sentence and figure use). English
strings follow; the two now unused ticket strings go. Other seeds do not change.
