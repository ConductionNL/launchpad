# Design

The frame already exists for placements that ask for an acknowledgement (REQ-ACK-011, workspace.css). Reusing its class
keeps one definition of the bar and inset; the extra `--announcement-flat` class only flattens the announcement card,
so an acknowledgement placement holding other content is untouched. The option lives in placement content, as
`showFilter` and `singleRow` do, so any seed or template can opt in. Colours come from Nextcloud's primary variables;
the house style (thematiq) keeps the title's weight and colour.
