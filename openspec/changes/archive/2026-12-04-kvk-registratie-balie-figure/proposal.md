# kvk registratie start page counts the balie appointment

## Why
Board kvk/LpStart shows four figures: 7 zaken op mijn naam, 1 afspraak balie, 2 termijnen deze week, 3 vragen van het
KCC, and the sentence "Je hebt vandaag 1 afspraak aan de balie, 7 zaken op je naam en 2 termijnen die deze week
aflopen." The seed showed "over tijd" in place of the balie figure and left the appointment out of the sentence
(coordinator fix list, reports 20261202-1038 and 20261202-1215).

## What changes
Configuration only. The kvk-boards seed's `registratie` title widget:
- replaces the "over tijd" figure by "afspraak balie" in second place, counting today's Pipelinq `appointmentBooking`
  objects (confirmed, pending-deposit, completed), the same register source the `kcc` page's "afspraken balie vandaag"
  figure already uses, coloured with the KVK action colour (#aa418c on the board);
- adds a summary count `appointments` with that source in front of the sentence.
English strings follow in kvk-boards.en.json. No code changes; other seeds untouched.
