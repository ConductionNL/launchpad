---
kind: code
depends_on: []
chain: []
---

# Proposal: widget-config-dialog-board

## Why

Boards are canon (REVIEW-LAUNCHPAD.md). The board LpWidgetInstellen draws one configure window for every widget, and
the pixel pass of 28 November 2026 (done-launchpad, cloud) found that REQ-WDG-010 asks for a different window:

| | board LpWidgetInstellen | REQ-WDG-010 today |
|---|---|---|
| title | "Widget instellen: Live gegevens" (the type's name in the title), 20 px, left aligned | "Add Widget" / "Edit Widget", centred |
| kicker | the dashboard's name above the title ("Managementinformatie") | none |
| type | no type select: the type was chosen in the widget picker (LpWidgetKiezen) | a type `<select>` at the top in create mode, changeable |
| sections | "Inhoud", then "Opmaak", then "Voorbeeld" where the type has a preview; one Opmaak section | the form's own appearance fields plus a second "Appearance" section (Show title, Custom title, background, icon) |
| layout | short fields side by side in two columns (Koppeling / Waarde uit het antwoord, Eenheid / Verversen, Titel / Kleur) | one column |
| footer | Annuleren / Opslaan in both create and edit | Cancel / Add (create), Cancel / Save (edit) |

The board adds a line: "Elke widget heeft hetzelfde venster: Inhoud, dan Opmaak." The coordinator ruled on
28 Nov 2026 (14:35Z, COORDINATOR-QUEUE.md) that the board wins and the spec follows, under SPEC AND DESIGN FIRST:
this change amends REQ-WDG-010; the layout work in nextcloud-vue's `CnAddWidgetModal` and the launchpad build wait
until this change is merged.

## What changes

- `widgets`, REQ-WDG-010 modified:
  - the configure window has no type select, in create and in edit mode; the type is chosen in the widget picker;
  - its title is "Set up widget: <type name>" (nl "Widget instellen: <type>") in both modes, with the dashboard's name
    as a kicker above it; "Add Widget" and "Edit Widget" go;
  - the body is the sections Content ("Inhoud"), Appearance ("Opmaak") and, for a type with a preview, Preview
    ("Voorbeeld"), in that order; there is one Appearance section per window: the shared title, show-title, colour,
    border, background and icon controls are part of it and are not repeated in a second section;
  - short fields sit two per row from 720 px window width, one per row below;
  - the footer reads Cancel / Save in both modes;
  - choosing another type means cancelling and picking it in the widget picker; the "Switching type resets form state"
    scenario goes with the select.
- The "One entry point adds every kind of widget" scenario no longer keeps the type select visible: picking a
  Launchpad type opens the configure window titled with that type.
- The "Open in create mode with preselected type" scenario folds into create mode (there is no longer a select to hide).

## Out of scope

- Each widget type's own Content fields (the board's Live gegevens, Afbeelding, Agenda, list, calculated-field and map
  variants): their forms keep their own requirements; this change sets the window around them.
- The widget picker itself (LpWidgetKiezen, REQ-WDG-048 miniatures).
