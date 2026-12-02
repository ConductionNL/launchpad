# Design

The vaartveld boards draw one launchpad page, LpStart (the teacher's working day: Vandaag eerst, Mijn werk, De rest
van vandaag, Verder waar u was, Van de school, Alle apps). The mentor, pupil and administration pages reuse that
widget family and grid, with the records each role works on; no new widget type is needed.

Teachers share one group page because every teacher's working day has the same shape; the figures are per signed-in
user (`@me`). The other three are own pages (`type: user`), because their content is about one person.

Fenna's page names her learner record by its fixed uuid (`ee02000a-...-534`): an assignment lists learners by record,
not by user id, so `@me` cannot reach it. That uuid is fixed in learniq's generated set.

Texts carry no calendar dates: the set's dates move with the load day (ExampleSetDates), the news does not.
