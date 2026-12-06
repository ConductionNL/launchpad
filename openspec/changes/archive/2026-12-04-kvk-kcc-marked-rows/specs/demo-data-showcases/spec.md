# demo-data-showcases Delta

## ADDED Requirements

### Requirement: The kvk KCC Mail and Recente bestanden cards draw marked rows

The kvk `kcc` page's Mail and Recente bestanden placements SHALL set `content.itemLayout: "marked"` and a mark colour,
so each row is a bar, a title and a meta line without avatars or thumbnails (board kvk/Dashboard).

#### Scenario: Recente bestanden on the KCC page
- **GIVEN** the kvk example set seeded
- **THEN** the Recente bestanden placement has `itemLayout` `marked` and `--cn-nc-widget-item-mark-color` in its cssVars
