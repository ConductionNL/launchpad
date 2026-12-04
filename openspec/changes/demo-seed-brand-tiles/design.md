# Design

- `DemoSeedWidgets` gets an optional `imagePath` closure (file under `img/` to its web path); `DemoSeedService` passes
  `DemoSeedContent::imagePath()`, which uses the instance's URL generator (launchpad may live in `apps/` or
  `custom_apps/`). Without it the path is `/apps/launchpad/img/<file>`.
- A catalogue tile with a known `brand` short-circuits `tileFields()` into a custom launcher tile with `tileIconType`
  `url`, the brand colour and `#ffffff` text, so it renders exactly as the default bundle's brand tiles. The entry's
  `iconOnly` reaches the content as for every tile entry. An unknown brand is an ordinary launcher tile.
- `seedCatalogue()` skips brand tiles.
- The welcome banner reuses the header widget's `banner: true` mode (welcomeBanner.js); its kicker is the theming name,
  so Baarn reads "Gemeente Baarn" without a rename.
