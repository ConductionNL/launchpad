# Design

The title widget root becomes a two-column grid in this mode: column 1 holds the text (row 1) and the figures (row 2,
`justify-self: start`, their own width); column 2 holds the actions dock across both rows at the top. The grid's
content is centred vertically in the cell, as the flex row was. A grid instead of a wrapping flex row keeps the More
control from taking a row of its own under the figures.

Generic: the option is named by what it does and works for any dashboard with title figures.
