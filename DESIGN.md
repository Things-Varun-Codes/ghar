# Design

Ghar is a private home on the web for one household, of any size, age mix or culture. It's used
mostly as a phone PWA, in moments of a few seconds: design phone first. It's warm, calm and plain,
never a tool, a feed or a social network. Copy is warm and a little funny, never assumes a couple,
and is English only. Things that are done are treasures, never tasks crossed off.

The values (colours, sizes, durations) live in `resources/css/app.css`; this file says how to use
them. The shipped CSS and components are the source of truth.

## The look: a fridge door

- **One house, many rooms.** Chrome is the same everywhere: the frame and sheet (`.shell-frame`,
  `.shell-sheet`), page titles (`.page-h1`), pill buttons, 12px fields, 16px cards, list order
  (tabs, then search and sort). Character lives on each room's own objects.
- **Three faces**, registered through `fonts:` in `vite.config.ts`, never `@import`. Figtree for
  reading: 400, and 600 for card titles, small headings and what is current; amounts stay in it.
  Fraunces (`--font-display`), upright only, is variable: its optical size follows the font size,
  so it is self-hosted from `resources/fonts` (Google's provider can't ask for that axis). Titles
  and Home's date take 500 (`--weight-display`) or 400, the wordmark 600 (`--weight-mark`).
  Fraunces has no lining figures, so it carries numbers only at display size (Home's date, a
  year); an amount in a row or column is always Figtree.
  Kalam (`--font-hand`) for what someone wrote in Our Exchange: notes, coupons, citations; it has
  no italic, so it is never slanted. Elsewhere, italic means "filled in". No fourth face, no text
  under 13px, no tracked capitals, no small label above a title; sizes come from the `--text-*`
  scale.
- **Colour has jobs.** Warm ink on warm white by day, warm light on warm dark by night (each
  person picks Light, Dark or their device's setting in Settings → Appearance); never pure black or
  cold grey. What you press is a deep ink pill (`--shell-action`): ink by day, warm light by
  night. Coral is rare, and one colour day and night (`--shell-coral`, white on it): it marks
  where you are (the current nav item and tab), what needs you, the Fab and Ghar's mark, and
  nothing else. As text or an icon it is `--shell-accent-text`, lighter at night to keep 4.5:1.
  What is selected or current sits on a warm ink wash (`--shell-accent`, `--shell-nav-active`),
  never pink; the bottom bar's current room is coral on that wash at night and on paper by day, in one pill behind icon and label. `--magnet-*` marks people on Home and nothing else. Destructive stays outlined
  until the final confirm. No side stripes.
- **Shapes and depth:** the `--radius-*` tokens only. The page is a shade warmer than a card, and
  the chrome (top bar, sidebar, bottom bar) is the page itself, parted from what scrolls under it
  by a hairline. A card at rest has no border: it sits on a soft ambient shadow in the house ink
  (`--shell-card-shadow`; at night `--shell-night-edge` draws its edge), which deepens when a card
  that opens something is hovered (`--shell-card-shadow-hover`). Paper (Home's slips, Our
  Exchange's notes, forms and expense slip, Our Shelf's list scraps on a door) keeps its own edges
  and shadow; a scrap's edge is `--shell-paper-edge` at `--radius-paper`, and floating layers
  their own. Never a card inside a card: a room's door is one card: its peek is the top
  region, straight on the card with no wash, edge or shadow of its own, and a group of small
  cards sits under a heading, not in a box. On Our Shelf a door's peek is one height for covers and
  framed lists: where four doors share a row, two larger covers (or two names) fill it, never
  three small covers over a gap. Fields keep their `--shell-border-input` edge (3:1
  on a card and on the page). A fill moves toward the ink
  on hover (darker by day, lighter by night), never away from it.
- **Shared recipes, not copies:** `.shell-press` (buttons), `.shell-field`, `.shell-lift` (a card
  that opens something), `.shell-hit-44` (every tap is at least 44px), `.shell-card-stretch` +
  `.shell-card-link` (a card opens from anywhere on it). Breakpoints are `@variant md` / `lg` in CSS
  and `useIsPhone()` / `useHasSidebar()` in TSX; layers are the `--z-*` tokens.
- **A person has a face.** `PersonAvatar` sits before every name, as decoration beside a printed
  first name. The one exception is a History timeline card, where the face on the rail is the only
  "who". The Exchange's forms choose people by face.
- **No emoji in the UI**, except History's fixed reaction set. `HeartMark` is the one drawn mark.
- **Ghar's own mark** (the roof over a heart) is `public/favicon.svg` and nothing else: the tab,
  `AppMark` beside the name in the header, sidebar and sign-in page, and the loading screen all
  show that file (in-app as a mask, so it takes the coral of the current theme), and
  `npm run icons` draws the app icons from it.
- **Home does work:** today's date, "Needs you" as slips pinned by the sender's face, "New this
  week", birthdays coming up. Rooms are in the bottom bar (phone) and sidebar (from 1024px), never
  on Home.

## Colors

Every colour is a `--shell-*` token in `app.css`, an OKLCH `light-dark(day, night)` pair with a
warm hue (60–85 for neutrals, 35–38 for coral). Use the token by its role; never copy its value.

| Role                                                           | Token                                                                                                                                                |
| -------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------- |
| Page ground                                                    | `--shell-bg`                                                                                                                                         |
| Top bar, sidebar, bottom bar (the page ground)                 | `--shell-chrome` (Tailwind `--sidebar`)                                                                                                              |
| Card, sheet, field                                             | `--shell-surface`                                                                                                                                    |
| Hairline, field edge                                           | `--shell-border`, `--shell-border-input`                                                                                                             |
| A card at rest, hovered                                        | `--shell-card-shadow`, `--shell-card-shadow-hover`                                                                                                   |
| Reading text, quiet text                                       | `--shell-text`, `--shell-text-muted`                                                                                                                 |
| What you press                                                 | `--shell-action` on `--shell-action-fg`, `--shell-action-hover`                                                                                      |
| Where you are, the Fab, the mark                               | `--shell-coral` on `--shell-coral-fg`                                                                                                                |
| Coral as text or an icon (needs you, the current tab's label)  | `--shell-accent-text`, `--shell-attention`                                                                                                           |
| Selected, the current nav item                                 | `--shell-accent` / `--shell-nav-active` ink wash with `--shell-accent-fg`                                                                            |
| The bottom bar's current room (one pill behind icon and label) | `--shell-accent-text` on `--shell-nav-active` (night) or `--shell-surface` with a hairline (day: an ink wash would take the coral label under 4.5:1) |
| Destructive                                                    | `--shell-destructive`, outlined until the final confirm                                                                                              |
| Over a photo (never flips)                                     | `--shell-ink-fixed`, `--shell-paper-fixed`                                                                                                           |
| People on Home only                                            | `--magnet-1` … `--magnet-5` (coral, sage, sand, sky, lilac)                                                                                          |
| Money in / money out                                           | `--shell-money-in` (sage), `--shell-money-out` (amber)                                                                                               |

## Typography

Sizes are the `--text-*` scale; from `lg` the body, small and meta steps rise one px (17/15/14), phones keep 16/14/13; weights stop at 600; page and section titles take
`--tracking-display` (-0.01em), and titles under 24px keep normal tracking.

| Use                                                                                 | Face         | Token                                |
| ----------------------------------------------------------------------------------- | ------------ | ------------------------------------ |
| Page title (`.page-h1`)                                                             | Fraunces 500 | `--text-page` (30–36px)              |
| Section, dialog and sheet titles                                                    | Fraunces 500 | `--text-title` (24–26px)             |
| The top bar's title                                                                 | Fraunces 500 | `--text-subhead` (20px)              |
| In-page section label (`.shell-section-label`: Home, Groups, Activity, On this day) | Figtree 600  | `--text-small`, `--shell-text-muted` |
| Card titles                                                                         | Figtree 600  | `--text-card` (18px)                 |
| Reading text and input values                                                       | Figtree      | `--text-body` (16px)                 |
| Helper, caption, error                                                              | Figtree      | `--text-small` (14px)                |
| Label, meta (the floor)                                                             | Figtree      | `--text-meta` (13px)                 |
| A note body, a coupon title                                                         | Kalam        | `--text-hand` (19px)                 |

## Theme layers

1. `--shell-*`: the one palette, defined only on `:root` in `app.css`. Rooms never define them.
   Each colour is a `light-dark(day, night)` pair. `color-scheme` is set only on `:root` and
   `:root[data-theme=…]`: the build turns `light-dark()` into variables it toggles on exactly those
   rules, so a subtree can't stay light. What must not flip uses `--shell-ink-fixed` /
   `--shell-paper-fixed` (type and scrims over a photo); shadows use `--shell-shadow-ink`.
2. `--<room>-*`: a room's identity (radii, textures, font roles). Colours here only alias or mix
   `--shell-*`, never a literal, and never another room's tokens.
3. `.<room>-*` classes scoped under `[data-app='<slug>']` (a portaled root that carries `data-app`
   itself uses `[data-app='<slug>'].<class>`). Keep `style={{…}}` for values computed at runtime.

A room wraps its pages in `RoomScope`. Shared components take a room's look through variables it
sets in its scope (`--list-nav-*`, `--form-sheet-*`) or classes the caller passes, never by forking.

## Components

- **Page chrome** is `Page` (title, actions, tabs, FAB). Below `lg` the shell's top bar carries the
  page title and the way back, so the page's own `h1` is read only by screen readers there; a page
  whose title may not fit the top bar keeps it visible. Desktop shows the `h1`.
- **Adding** the page's main thing is a `Fab` (round coral +, bottom corner), not a header button.
- **States:** a slow, empty or failing surface uses `LoadingState`, `EmptyState`, `ErrorState`.
- **Lists** follow one order: `SegmentedTabs` (with counts where they help), then `ListNavBand` (search, filter, sort), then rows.
- **Tabs** (`SegmentedTabs`) are the page's top tabs: below `lg` a bar under the top bar that sticks
  there, ink with a coral line for the current one. They come first in the page so they meet the
  top bar. A filter inside a tab is `look="pill"`, so the two levels never look alike.
- Controls are shadcn on Base UI in `resources/js/components/ui`. Don't hand-roll a tab, radio, toggle, tooltip,
  menu, switch, field or skeleton; restyle the primitive. Compose with `render`, never `asChild`. A
  link that looks like a button is a `Link` with `buttonVariants()`, not a `Button`.
- Use the `resources/js/components/ui` overlays, not raw Base UI parts: they carry the room's `data-app` into the
  portal. A tooltip is never the only place something is said.
- One or two fields: a dialog. Composing: `FormSheet` (bottom on a phone, right from `md`). A yes/no
  question: `ConfirmDialog`.
- A dialog or sheet closes by its close button (or Escape, or back), never by a swipe or a press
  outside: a stray touch must not cost someone what they were writing.
- A quiet action beside an outlined button is `variant="link"` with an icon, not `ghost`, which has
  nothing to show it can be pressed on a phone. Suggestions to pick from are filled chips.

## Motion

Soft and with a reason. One easing (`--ease-ui`) and the `--dur-*` durations; leaving is quicker
than arriving; nothing bounces, overshoots or loops, and there are no page transitions. Overlays
use Base UI's own CSS animations. Everything else uses the presets in `resources/js/components/motion`, on a
wrapper, never on an element with `.shell-press` or `.shell-lift`, or above a `Fab`. A page's first
rows settle in once; later rows appear in place. The History timeline is the one exception: its
rows rise in as they scroll into view (`SettleItem`'s `reveal`) and its rail fills with the scroll
(`ScrollFill`). Small things that change (a tick, a stamp) scale
in. Reduced motion is already handled; don't add a media query for it. The one exception is a
postcard turning over, a CSS transition that carries its own.

## Rooms

- **Our History:** a tender journal. Dates, years and counts are ink, never coral. A moment's photo
  is a small print with a paper border. A timeline card is a quiet reading surface: the whole card
  opens the moment, and editing lives in the sheet.
- **Our Shelf:** a shelf of loved things, one look for every list. A done thing gets a sticker and
  keeps its full colour. A card's edge has two controls, done and "⋯". Icons are ink, never coral;
  with no picture, the list's icon sits on the accent wash.
- **Our Exchange:** paper. The postcard, A6: a picture on the front with a paper border, and on the
  back the note on plain paper, signed, with who it's to, a perforated stamp and a postmark; the citation as an official form, the
  coupon as a voucher, all in the house ink. The stamp is the only thing in capitals. No coral on
  the papers. Expenses read as a till receipt: a slip (torn along its foot) says
  where you stand as one sentence with one coloured figure, and from 1024px sits beside what it
  sums up. The landing and Expenses show only that total; who owes whom, and settling it, is the
  Balances page the slip opens. A group's slip lists only the payments you make or receive.
  Groups are doors, each showing one line of its slip. The ledger is a paper sheet of ruled lines
  under month headings: a line has its category's icon in ink, what it was, the amount and your
  share of it, and opens that expense's own receipt, with its activity and a "⋯" to edit or
  delete. Only a standing or a payment takes the money colours, and everywhere it keeps its
  words, except on a group's door: there the amount stands alone, its sign (+ or −) and colour
  carrying the direction, with "You owe" / "You are owed" kept for screen readers. A share is ink. Nothing owed is stamped Settled. What clears a debt is an outlined button. On a
  form the amount comes first, set large, and people are chosen by face, the viewer as "You".
