# default-widget-bundle Delta: welcome-banner-plain-look

## ADDED Requirements

### Requirement: A welcome banner can wear the plain look (REQ-DWB-009)

A welcome banner placement (`widgetId: "header"`, `content.banner: true`) MAY set `content.bannerLook: "plain"`. It SHALL
then be drawn as board LpToday draws it: one deep brand colour (the house style's deep primary, else the primary colour)
for the card and its edge, no skyline, the text 20px in and centred in the card, a 13px kicker, a 24px greeting and a
14px line. Without the key the banner SHALL keep the look of board LpIntranet.

#### Scenario: Today's banner
@e2e exclude Unit: vitest src/utils/__tests__/welcomeBanner.spec.js; compdiff LpToday
- **GIVEN** the zuiddrecht seed's Today with its welcome banner set to `bannerLook: "plain"`
- **WHEN** Pieter opens Today
- **THEN** the banner is one deep blue card without the skyline, "Good morning, Pieter" 24px and centred
