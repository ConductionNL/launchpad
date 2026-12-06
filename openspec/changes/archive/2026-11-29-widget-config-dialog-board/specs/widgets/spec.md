# Delta: widgets

## MODIFIED Requirements

### Requirement: Widget Picker (REQ-WDG-010)

The widget picker MUST be implemented as a single modal that handles both creation and editing flows. The type of the widget MUST be chosen before the modal opens (in the widget picker, board LpWidgetKiezen, or by the placement being edited); the modal MUST NOT show a type selector to LaunchPad users. The modal MUST present the configuration window drawn on board LpWidgetInstellen: the dashboard's name as a kicker, the title "Set up widget: <type name>", the sections Content, Appearance and (for a type with a preview) Preview in that order, and a Cancel / Save footer. Submit MUST emit `{type, content}` where `content` carries only the fields relevant to the selected type — fields belonging to other types MUST NOT be included.

#### Scenario: Open in create mode

- GIVEN no widget is being edited and the user picked the type "Live data" in the widget picker
- WHEN the modal opens with `show=true, initialType='livetile', editingWidget=null`
- THEN the modal MUST NOT render a type `<select>`
- AND the title MUST read `t('Set up widget: {type}', {type: 'Live data'})` (nl "Widget instellen: Live gegevens"), left aligned
- AND the dashboard's name MUST be shown as a kicker above the title
- AND the form area MUST render the sub-form of that type
- AND the footer MUST offer `t('Cancel')` and `t('Save')`

#### Scenario: Open in edit mode

- GIVEN an existing widget placement is being edited
- WHEN the user opens the modal with `editingWidget={type:'image', content:{url:'/img/x.png', alt:'X', fit:'cover'}}`
- THEN no type `<select>` MUST be shown (a placement's type cannot change through edit)
- AND the title MUST read `t('Set up widget: {type}', {type: 'Image'})`, the same title as in create mode
- AND the image sub-form's fields MUST be pre-filled from the editing widget's `content`
- AND the footer MUST offer `t('Cancel')` and `t('Save')`

#### Scenario: One Content and one Appearance section

- GIVEN the modal is open for any widget type
- THEN its body MUST show a Content section ("Inhoud") with the type's own fields first
- AND then one Appearance section ("Opmaak") that holds the title, show-title, colour, border, background and icon controls the type offers
- AND a control MUST NOT appear twice (no second "Appearance" section repeating Show title or Custom title)
- AND a type with a preview MUST show it last, in a Preview section ("Voorbeeld")

#### Scenario: Short fields sit side by side

- GIVEN the modal window is at least 720 px wide
- WHEN a section holds short fields (a select, a unit, a refresh interval, a title and a colour)
- THEN they MUST be laid out two per row, as the board draws them (Koppeling | Waarde uit het antwoord, Eenheid | Verversen, Titel | Kleur)
- AND below 720 px every field MUST take the full width

#### Scenario: Another type means picking again

- GIVEN the modal is open in create mode for the type "Text"
- WHEN the user wants an image widget instead
- THEN they MUST cancel and pick "Image" in the widget picker; the modal offers no type switch
- AND no input of the cancelled form MUST carry over to the next form

#### Scenario: Submit emits only relevant fields

- GIVEN the user fills the text sub-form with `{text: "Hello", fontSize: "16px"}`
- WHEN they click `Save`
- THEN the modal MUST emit `submit({type: 'text', content: {text: 'Hello', fontSize: '16px'}})`
- AND `content` MUST NOT contain image fields like `url`, `alt`, etc.

#### Scenario: One entry point adds every kind of widget

- GIVEN a user who may edit the dashboard
- WHEN they open the More menu or a dashboard's row menu
- THEN there MUST be one "Add widget" entry, and no separate "Add custom widget" entry
- AND "Add widget" MUST open the widget picker, which lists the Nextcloud widgets, the apps and, under "Widgets from Launchpad", each Launchpad widget type (Text, Image, News and the rest)
- AND picking a Launchpad type MUST close the picker and open the configuration window in create mode, titled with that type and without a type select
- AND a search MUST filter the Launchpad types by name, as it filters the other widgets

Decided on 22 Nov 2026 (Ruben): two add buttons for one job confused people; the board LpWidgetKiezen draws one "Add widget" window that lists the Launchpad widgets in it. Decided on 28 Nov 2026 (coordinator, boards are canon): the configuration window follows board LpWidgetInstellen, so the type select and the separate Add/Edit titles go.

#### Scenario: Widget picker displays available widgets
- GIVEN the user wants to add a widget
- WHEN the widget picker opens via `WidgetPicker.vue`
- THEN all available Nextcloud widgets MUST be listed
- AND each widget MUST show its icon and title

#### Scenario: Widget picker filters installed widgets
- GIVEN 10 Nextcloud widgets are registered
- WHEN the widget picker opens
- THEN all 10 widgets MUST be shown
- AND widgets already on the dashboard SHOULD still be available (duplicates allowed)

#### Scenario: Widget selection creates placement
- GIVEN the user selects "weather_status" from the picker
- WHEN the selection is confirmed
- THEN POST /api/dashboard/{id}/widgets MUST be sent with the selected widgetId
- AND GridStack MUST auto-place the new widget at the next available position
