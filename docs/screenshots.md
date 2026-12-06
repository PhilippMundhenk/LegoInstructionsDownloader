# Screenshots

All pictures come from a demo instance with synthetic sets from the source simulator
(`tools/source-sim/`), built by `tools/dev.sh npm run screenshots` (`tools/screenshots.mjs`).
They are taken at device scale factor 2, in light and dark, on a 1280 px wide screen and on a
phone (390 px). CI builds them for every pull request and uploads them as the `screenshots`
artifact.

## Collection

The sets as a grid of cards: picture, brand, number, name and the instruction booklets. The bar
at the top carries the icon, the navigation and the menu.

| Light | Dark |
| --- | --- |
| ![The collection in light mode](screenshots/collection-light.png) | ![The collection in dark mode](screenshots/collection-dark.png) |

## Phone

Two cards per row and large touch targets.

| Light | Dark |
| --- | --- |
| ![The collection on a phone, light](screenshots/phone-light.png) | ![The collection on a phone, dark](screenshots/phone-dark.png) |

## Menu

The menu in the top bar switches the theme (system, light, dark) and the language.

| Light | Dark |
| --- | --- |
| ![The menu, light](screenshots/menu-light.png) | ![The menu, dark](screenshots/menu-dark.png) |
