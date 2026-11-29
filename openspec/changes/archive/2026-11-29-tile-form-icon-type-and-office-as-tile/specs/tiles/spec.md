# Delta: tiles

## MODIFIED Requirements

### Requirement: The tile form as LpTegelBewerken draws it (REQ-TILE-040)

Editing a tile SHALL open the App or link tile form (app-tile-widget REQ-APPTILE-004) as the widget's settings, from the
tile's pencil and from Edit in its right-click menu alike, titled "Set up widget: App or link tile" left-aligned under
the kicker "<container> · <dashboard>" (boards LpTegelBewerken and LpWidgetInstellen). For a link it SHALL hold, in this
order: the choice An app / A link with A link chosen, Title, Container, Web address with Internal address (optional)
beside it, Open in as three choice cards (Same tab, New tab, In Launchpad, next to the tiles), Icon, Check availability;
beside them the Appearance panel with the preview, Tile colour, Text colour with its contrast line, what is on the tile
and Pin. The Icon field SHALL start with "Icon type" as three choice cards, Icon, URL and File, with the picker under it
following the choice: the icon set picker for Icon, an address field for URL and the file chooser for File; it SHALL
open on the type the stored icon has. The form SHALL NOT show a second Appearance block (Show title, Custom title or a
second Icon). Delete tile SHALL sit at the bottom left, Cancel and Save at the bottom right. The former tile types
(single sign-on, legacy Windows program, program on this computer) SHALL NOT be offered as choice cards: an app that
opens that way is chosen from the app list, where its catalogue entry says how it opens. A tile stored with one of those
types SHALL keep opening as before and its form SHALL show its launch fields under "How it opens".

#### Scenario: Edit the case system tile

- **WHEN** Pieter opens the settings of the link tile Zaaksysteem
- **THEN** the form is titled "Set up widget: App or link tile" under "<container> · <dashboard>"
- **AND** it shows A link chosen, the fields in the order above, New tab chosen, and the Appearance panel with Tile
  colour and Text colour

#### Scenario: Icon type

- **GIVEN** the form of a link tile with an icon from the icon set
- **WHEN** Pieter chooses URL under Icon type
- **THEN** an address field replaces the icon set button, and the address he types becomes the tile's icon
- **AND WHEN** he chooses File, the file chooser replaces the address field

#### Scenario: Edit from the right-click menu

- **WHEN** Pieter right-clicks the link tile Zaaksysteem in edit mode and chooses Edit
- **THEN** the same tile form opens, with no Show title, Custom title or second Icon field
