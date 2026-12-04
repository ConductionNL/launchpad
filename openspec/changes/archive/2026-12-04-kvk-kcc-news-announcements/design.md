# Design

The announcements widget, not the news (RSS) widget: the board's items are internal KVK news with a category, which
is what launchpad's announcements are, and the seed already publishes them for kvk-registratie and kvk-kcc (Sanne
and Esmée both read them). Compact display is the existing row layout "title / category · day". Limit 3 = the three
seeded announcements; the team page keeps its own `excludeCategories: ["IT"]`, the KCC board shows IT.
