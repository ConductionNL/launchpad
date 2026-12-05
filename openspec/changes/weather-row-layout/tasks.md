# Tasks
- [x] WeatherWidget `layout: row`
- [x] vitest: row markup, default unchanged
- [x] zuiddrecht seed: Today's weather `layout: row`
- [x] Row centred in the whole card (12px above, against the content box's 12px inset below)
- [x] Measure zuiddrecht style=baarn LpToday weather card
  - MEASURED 5 Dec (live-launchpad-1): NC 34.0.6 + PostgreSQL 16, php -S, launchpad development 26e4569 with nextcloud-vue development fe8f986d linked (carries #2926 and #2939; launchpad's lock still has 2.312.0-dev.21), OpenRegister main 0b96bd1a, thematiq development 6f41731, `launchpad:demo:load --seed zuiddrecht-boards --lang en`, baarn applied as workspace-demo apply_style (set confirmed, logo, logoheader, name, rename Zuiddrecht=Baarn, emails, menu pinned [], weather Baarn), pieter, compdiff (design-system 5b0aafe) LpToday --lang en --ds baarn --width 1920. Weather card 0 flags: icon 44px at the start, place 13px grey rgb(111,111,111), temperature 28px 700, condition 14px on its line, left-aligned; content inset top 69.8/69.8 after the centring (63.8 before). The sun's colour in baarn is thematiq#3013 (baarn's warning #7A4F00 drew it brown; now rgb(224,160,48) = board #E0A030).
