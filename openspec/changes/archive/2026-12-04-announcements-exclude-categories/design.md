# Design: announcements-exclude-categories

Placement content only, no backend change: the filter runs in the widget's `shown` list after the category filter and
before the limit, so `limit: 2` still yields two cards. Non-array values or empty names are ignored, so existing
placements render unchanged. Named by what it does; the kvk choice of "IT" lives in the seed.
