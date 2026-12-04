# Design: kvk-team-lead-hero-figures

- Figures keep the stat widgets' sources, formats and links; labels and icons drop because a figure shows its value above its caption, as on the board. Value colours are theme variables (`--color-primary-element` for open zaken and doorlooptijd, `--color-warning-text` for termijnen deze week, `--color-error-text` for over tijd).
- The board has five figures with a trend line under each. "wacht op ondernemer" and "afspraken balie vandaag" have no data source (the pause lives on the term instance, no stat reads the calendar), and the trend lines are computed comparisons a static `note` cannot carry truthfully. The band keeps "over tijd" as its own figure instead of the board's "2 al over tijd" trend line (decision to confirm).
- The board's subtitle sentence ("Het team heeft 42 open zaken ...") is computed; the header has no computed subtitle, so it is left out rather than written as static text.
- The doorlooptijd figure keeps "dagen doorlooptijd": its value is `summary.avgDays`, not working days.
