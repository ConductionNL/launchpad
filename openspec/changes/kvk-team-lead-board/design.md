# Design

Grid of 12 columns. Rows (y, height): header 0/3, figures 3/2 (four of 3 columns), bar lists 5/5 (6 + 6),
Termijnen in gevaar 10/6 (12), Team vandaag, Agenda, Nieuws van KVK 16/6 (4 + 4 + 4). The board's order top to
bottom is kept; the widgets are kept in that order in the file so the narrow layout reads the same way.

Card links use the generic `content.headerLink` every widget wrapper reads. The waiting figure uses OpenRegister's
generic `isnull` operator, so no new filter is needed.
