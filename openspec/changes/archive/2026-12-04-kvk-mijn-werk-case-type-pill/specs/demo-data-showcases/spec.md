# demo-data-showcases Delta

## ADDED Requirements

### Requirement: The kvk KCC Mijn werk rows name the case type, the company and the action

The kvk `kcc` page's Mijn werk placement SHALL extend each case with its case type, read its title as
"case type, company" and end each row in a badge naming the action (board kvk/Dashboard).

#### Scenario: An inschrijving case on the KCC page
- **GIVEN** the kvk example set seeded and a case of type "Inschrijving eenmanszaak" for "Bakkerij De Gouden Korst"
- **THEN** its Mijn werk row reads "Inschrijving eenmanszaak, Bakkerij De Gouden Korst" with the badge "Inschrijven"

#### Scenario: An uitschrijving case
- **GIVEN** a case of type `kvk-uitschrijving-onderneming`
- **THEN** its badge reads "Uitschrijven"
