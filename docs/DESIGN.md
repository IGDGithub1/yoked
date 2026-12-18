# Design

The look is chosen: **A's layout with violet, and yellow for wins**. The reference screens (gym
mode, this week, colours and type) and the app icon are on the design canvas, on the "Chosen
look" page. The tokens live in `app/src/styles.css`. Use them; do not add colours inline.

## Layout (from direction A)

Calm and exact, like a good coach's clipboard. One thing to do next on each screen, in violet.
White cards with a thin border on a pale lavender page, 20 px card corners, rows divided by
hairlines. Numbers are large and use aligned digits. Touch targets are at least 44 px; the main
action is a full-width 56 px button.

## Colour

| Token | Hex | Use |
|---|---|---|
| `--ground` | `#F6F4FF` | Page background |
| `--surface` | `#FFFFFF` | Cards |
| `--field` | `#F3F0FF` | Steppers and other filled controls |
| `--tint` | `#ECE7FF` | Selected items, today's row |
| `--line` | `#E4E0F5` | Card borders |
| `--divider` | `#EFECFA` | Rows inside a card |
| `--field-border` | `#8E86B8` | Input borders (3.4:1 on white, so the field can be seen) |
| `--ink` | `#1C1645` | Text; dark strips such as the rest timer |
| `--muted` | `#5E5A7A` | Secondary text (6.0:1 on the page background) |
| `--violet` | `#6D4AFF` | Main buttons, done marks (white text on it: 5.2:1) |
| `--violet-ink` | `#5433E0` | Links, text on tint (6.0:1 on tint) |
| `--yellow` | `#FFD43B` | Wins and live moments |
| `--yellow-soft` | `#FFF4C2` | Gentle highlight |
| `--danger` / `--danger-tint` | `#B4213A` / `#FFEDEF` | Error messages (5.8:1) |

### Yellow

Yellow marks the good moments: a new best, today's workout, the running rest timer. It will also
be in the app icon.

- Always a **fill with ink text on it** (11.8:1), or a **mark on ink** (the rest timer's digits).
- **Never yellow text or thin yellow lines on a light background**: against the page it is 1.3:1
  and cannot be read.
- Use it sparingly. If more than one or two things on a screen are yellow, none of them stands
  out.

## Type

- **Inter Tight** (700, 800 for the wordmark): headings and big numbers.
- **Inter** (400 to 700): everything else.
- Both are self-hosted from the `@fontsource-variable` packages (OFL), so no page loads anything
  from Google. Browsers fetch only the character sets a page uses.
- Sizes: screen title 30–32 px, exercise name 30 px, card title 17 px, body 15 px, secondary
  13 px, small capitals labels 12 px with 0.06 em tracking.

## App icon: Yolk

A fried egg on a violet tile: Yoked, yolked. The white is slightly irregular and the yolk sits a
little up and to the left, so it reads as an egg rather than a target.

- **One drawing, several crops.** `app/scripts/icons.mjs` holds the drawing and writes every file
  in `app/src/icons/`. To change the icon, edit the script and run `npm run icons` in `app/`,
  then commit the outputs. Do not edit the PNGs by hand.
- **Tile** (rounded, transparent corners): `icon.svg` for the sign-in logo, `icon-192.png` and
  `icon-512.png` for installed apps on a computer.
- **Favicon**: `favicon.svg` and `favicon-32.png`, without the highlight and with a slightly
  larger egg, because they are shown at 16 to 32 px.
- **Full bleed** (violet to the edges): `apple-touch-icon.png` for iOS, which rounds the corners
  itself, and `icon-maskable-512.png` for Android, which crops to a circle or squircle. The egg
  stays inside the central 80% circle that Android always keeps.
- The build gives every icon a content-hashed name (the host caches images for a year) and
  writes `manifest.webmanifest`, which lists them; see `webManifest()` in `app/vite.config.ts`.
- **Logo lockup**: the tile at 48 px, then "Yoked" in Inter Tight 800, 12 px apart.
- Keep the icon violet, white and yellow. Do not put it on a background that is violet too.

## Not decided yet

- **Dark mode.** The app is light only for now (`color-scheme: light`).
