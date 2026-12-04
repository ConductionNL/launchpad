# Design: kvk-team-lead-figure-notes

The header widget's figure note (`figures[].note`) is static text, so the board's lines are written as they are.
They describe the fictional kvk demo team (the seed's own story), like the board does. A note computed from data
("+N since <day>") would need a generic delta source on the header figure; not built here.

The Doorlooptijd header note keeps "werkdagen, afgesloten in de afgelopen maand": the board's "in november" names the
board's date, and the seed uses date offsets, so a fixed month would go stale.
