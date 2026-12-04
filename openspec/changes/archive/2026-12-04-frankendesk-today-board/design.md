# Design: La Frankendesk start page as board LpToday

- **Model.** The kvk seed's `kvk/LpStart` already draws a greeting band with figures above cards on 48
  columns; the same widget types and options carry La Frankendesk's texts.
- **Element.** No widget reads Element (Matrix). The card is a `links` list of rooms, each to the Element
  path on the demo host, with fictional last lines.
- **Contacten.** The board lists recent contacts; Pipelinq's ticket list (the customer questions assigned
  to the user) is the nearest live source. Decision to confirm.
- **Band.** The greeting band and its figures are #2943's (change frankendesk-today-band); this change
  only widens it to the 48-column grid and lays out the rows under it.
