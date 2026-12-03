# Design

The option lives on the title widget because that widget owns the page's header row, where the More button docks.
`menuButtonKind(placements)` reads it; Views passes it down DashboardMoreMenu to LaunchpadMoreMenu as `triggerKind`.
Unknown values read as "more". The trigger gets `lp-more-menu__trigger--customize` and `data-trigger-kind` so a token set
can style it without touching other pages. On a phone the label is hidden as before; the pencil stays.
