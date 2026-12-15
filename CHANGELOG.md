# Changelog

Each section here is put together from the change files in `.changes/` by `npm run release`, so
don't edit this file by hand. The release workflow publishes a version's section as its GitHub
release notes. Versions follow [semantic versioning](https://semver.org):
a major version can need you to do something when you upgrade, and says what under **Upgrading**.
Minor and patch versions don't.

Before any upgrade, back up the database and the media volume (DEPLOY.md, "Backups and restore").
Migrations only run forward.

## [2.8.0] - 2026-12-15

### Changed

- Pages open much quicker, most of all in a home with years of moments, expenses and lists.
  Timeline, Calendar, Gallery and Map, the sections of Our Exchange, and an expense group's tabs are
  fetched in the background before you tap them.
    - The calendar loads a small picture for each day, and fetches the whole moment when you open it.
    - Lists in Our Shelf and Our Exchange load 20 at a time instead of 50, and the rest as you scroll.
    - A page can be a little behind what someone else just added: up to five minutes in Our History,
      less elsewhere. Your own changes always show, and pulling down on a phone refreshes it.
- Sheets and dialogs no longer close when you swipe them away or tap outside them. Use the close
  button at the top, so a stray touch can't close what you're writing.

### Fixed

- When adding a picture to a postcard, the example text was cut off on iPhones, and it was hard to
  tell what could be pressed.
    - **Remove** and **Save this prompt** now look like buttons you can press, each with an icon.
    - The ready-made prompts are filled chips, so they no longer look like **Make the picture**.

## [2.7.0] - 2026-12-15

### Changed

- Pages with photos and the map load faster, and use less data when you come back to them.
    - Browsers keep avatars and the smaller copies of photos for a day instead of an hour. A copied
      link to one of these now works for up to two days. Links to originals, videos, postcard pictures
      and receipts still stop within two hours.
    - Map tiles are kept on the server for a month, up to 64 MB, so a second device or person gets
      them without another trip to the map host.
    - Ghar's own scripts and styles are sent compressed, about a third of the size, even without a
      proxy in front that does it.
    - With photos in an S3 bucket, the timeline and gallery spend less time signing links.
- Switching between Home and your rooms is much quicker: once a page has opened, the others are
  fetched in the background, so they are usually ready when you tap.
    - With photos in an S3 bucket, every page also answers a little sooner.

### Fixed

- With the cache in Postgres, expired entries such as old place searches stayed in the database.
  They are now cleared every night.
- In a home that opens Ghar at more than one address, the map could stay blank for up to an hour
  after someone opened it at another one.

## [2.6.2] - 2026-12-15

### Changed

- Ghar has a calmer, more finished look: new fonts, dark ink buttons, quieter colours and cards that
  sit on a soft shadow instead of an outline.
    - Text is set in Figtree, and headings and Home's date in Fraunces. Home shows the date on one
      line, like "Mon 14 Dec".
    - Buttons you press are dark ink by day and light at night. The warm coral is kept for the add
      button, today's date and the sidebar's current room. On a phone, the room you're in is a coral
      icon and bolder label inside one pill.
    - Each room's doors are one card, with a glimpse of what's inside at the top. Postcards, citations
      and coupons sit on the card whole.
    - On Our Shelf, the pictures on a list's door fill its width.
    - On Our Exchange, Expenses comes first. A group shows where you stand as a signed amount, like
      "+£40.00" when you're owed or "−£12.50" when you owe, and the Expenses door says how many people
      you have to pay.
    - On a desktop screen text is a step larger and Home's column is wider. Section headings like
      "Needs you", "Groups" and "On this day" share one quiet style, and the frames on citations and
      coupons are softer.

## [2.6.1] - 2026-12-14

### Fixed

- After the server restarted, connected AI assistants could no longer reach Ghar until the keys that
  sign their tokens were fixed by hand.

## [2.6.0] - 2026-12-11

### Added

- Deleted Shelf lists and things, moments, comments, postcards, coupons and citations now wait in
  Admin → Bin for 30 days, where an admin can restore them.
    - A list comes back with everything that was in it when it was deleted.
    - A moment comes back with its links to Shelf things.
    - Postcards, coupons and citations show only who sent them to whom; the admin never sees what they
      say.
    - After 30 days they go for good, a postcard's picture included.
- A member can connect an AI assistant, such as Claude or ChatGPT, to act for them: it can read and
  change their Shelf lists and the things on them, and add, change, comment on and react to moments
  in Our History. For photos and videos it gives the member a link that opens the moment ready to
  add them. In Exchange it can read, send and answer the member's postcards, coupons and citations,
  and keep their shared expenses: add and change expenses, record refunds and repayments, settle up,
  and manage groups. It sees only the member's own mail and groups, and reading a postcard doesn't
  mark it read. Settings → Assistants shows the address to add and disconnects an assistant.
    - Off until whoever runs the install sets `MCP_ENABLED=true` (see DEPLOY.md). claude.ai and
      ChatGPT need the site on public HTTPS.
    - The assistant signs in as the member, two-step sign-in included, and asks them to approve it. It
      can do only what they can, and the household sees its changes as theirs.
    - Removing a member disconnects their assistants.

## [2.5.2] - 2026-12-10

### Fixed

- Ghar ran on older versions of the libraries behind error reports, charts and photo details.
    - They are now on their latest minor and patch versions.

## [2.5.1] - 2026-12-09

### Changed

- An expense group's Spending tab now opens on the group's own dates and can switch to just your
  share.
    - A trip's chart runs from its first expense to its last, day by day for up to six weeks. General
      still opens on the last 12 months.
    - Each category has its own bar, and tapping one opens those expenses for the same dates.
    - The Expenses list has the same period picker, and its expenses sit under a heading for each day.
    - The period picker no longer offers last year and this year as extra choices when a group's first
      expense is from this year.
    - Scrolling an expense group's list no longer draws its search and filter buttons over the tabs.

## [2.5.0] - 2026-12-09

### Added

- A group's expenses can be downloaded as a spreadsheet file (CSV), from the group's options menu.
  It lists every expense and repayment, oldest first, with what each person's share came to, so it
  also works as a copy to keep.
- In an expense group, the People filter can show only what involves you: what you paid, what was
  split with you, repayments you made or got, and refunds of your share.
    - The filter lists each payer as "You paid", "Ravi paid" and so on, and money that came back no
      longer counts as paid by whoever received it.
    - When nothing matches, a Clear filters button brings the whole list back.
- An expense can have a receipt: a photo or a PDF of up to 10 MB, added when adding or editing the
  expense. It shows on the expense's page, where tapping it opens it full size. Only people in the
  group can see it.
    - The group's activity says when a receipt was added, replaced or removed.
- An expense can have money come back: a return, a cancelled booking, part of a deposit. Open the
  expense and choose "Money came back".
    - It can be all of it or part, and there can be several refunds until everything has come back.
    - By default it goes back to everyone in the same proportions they shared it; it can go to only
      some people instead, each up to their own share.
    - It lowers what everyone owes, and Spending counts it against the original purchase, so a
      returned item drops out of the month it was bought.
    - Deleting an expense deletes its refunds, and restoring it brings them back.
- A group has a Spending tab that shows where its money went over a period you choose: this month,
  the last 3 or 12 months, this year, any earlier year, all time, or any dates you pick on a
  calendar. Repayments aren't counted, because they move money rather than spend it.
    - A chart shows spending over the period, by day for a month or less, by month for up to two
      years, and by year beyond that.
    - Categories show as one bar split by share, with each category's amount and percentage beneath
      it.
- A repayment can have notes too. Add them when recording a payment in a group; like an expense's
  notes, they show on the payment's page and searching the group's list finds them.
- An expense can be split by shares or by percentage, as well as equally or by exact amounts. Give
  each person a number of shares, such as 2 for someone covering two people, or a percentage that
  adds up to 100%.
    - Shares have − and + buttons beside each person. The form shows what each person's part comes to
      as you type, and the expense's page shows the shares or percentage beside each amount.

### Changed

- Notes and postcards are now one thing in Our Exchange: a postcard, with what you wrote on the back
  and, if you like, a picture on the front.
    - Every note already sent is now a postcard without a picture, and what was read stays read.
    - Writing a postcard starts with the note; "Add a picture" is optional, and a picture can go
      without a note.
    - In the list, a postcard with a picture shows it first; "Turn over" shows the back with the note,
      who it's to, the postmark and who it's from. A long note shows in full with "Read all".
    - Postcards no longer need an image model: without one, the admin can still turn them on and
      people write postcards without pictures.
    - Admin → Rooms has one Postcards switch in place of Notes and Postcards. It's on if either was
      on.

## [2.4.0] - 2026-12-09

### Added

- Our History's Gallery has an Add photos button. Pick photos and the new moment comes with its
  date, place and title already filled in, so all that's left is Save.
    - The date and place come from the photos. For photos taken today that carry no place, the browser
      asks once whether Ghar may use your location.
    - The title is the town or city. Change it, or the place, before saving or later from the moment.
- A group's expense list can be filtered by who paid, alongside the category filter, and sorted by
  amount, largest or smallest first.
    - Repayments count under the person who made them. The group's totals and balances stay the same
      whatever the filters.
- An expense can have notes. Add them when adding or editing the expense; they show on the expense's
  page, a note icon marks it in the group's list, and searching the list finds words in them.
    - The group's activity says when notes were added, edited or removed, but not what they said.
- On Our Shelf, a list's icon can be chosen from 105 more icons.

### Changed

- Expenses have fewer, broader categories, and a new one for Experiences. Expenses already filed
  under a merged category move to its new home.
    - Travel takes in taxis, buses, trains and flights. Bills takes in electricity, gas, internet and
      phone. Home takes in repairs and furniture. Entertainment takes in cinema.
    - Experiences is new: outings, tours, classes and other things you do.
    - Medicine is now Health, and School is now Education. Fuel stays its own category.

### Fixed

- On a wide screen, a message like "Expense added." covered the + button in the corner. It now
  appears beside the button.

### Security

- Ghar now runs on the latest security releases of Laravel and of the libraries that sign push
  notifications.
    - The sign-in limit now counts every attempt on an account, however its email is typed.

## [2.3.0] - 2026-11-30

### Added

- Members can sign in through the household's own identity provider (Authentik, Pocket ID, Authelia,
  Keycloak, Google and other OpenID Connect providers) with a second button on the sign-in page. It
  is off until the person running the install sets `OIDC_ISSUER`, `OIDC_CLIENT_ID` and
  `OIDC_CLIENT_SECRET`; DEPLOY.md's "Single sign-on" has the steps.
    - It signs in to an account that already exists and never creates one. Passwords keep working.
    - `OIDC_ONLY=true` turns password sign-in off, so the provider is the only way in: the sign-in
      page shows only its button, Settings loses Password and Two-step sign-in, and an invite finishes
      at the provider. Unsetting it brings passwords back as they were.
    - Each member connects it, or disconnects it, under Settings → Two-step sign-in.
      `OIDC_LINK_BY_EMAIL=true` links a first sign-in by its verified email address instead.
    - Two-step sign-in still asks for its code, unless `OIDC_ONLY` is set.
    - Signing in through the provider, or connecting it, sets your name, birthday and picture here
      from what the provider says. What it leaves out stays as it is, and the email address is never
      changed. The provider's client needs the `openid`, `email` and `profile` scopes.

## [2.2.0] - 2026-11-29

### Added

- Expenses now have categories, such as Groceries, Eating out, Rent and Taxis, each with its own
  icon. A group's list can be filtered by category.
    - When you add an expense, its category is picked from what you type: "Groceries" gets Groceries,
      "Taxi" gets Taxis, and a title the group has used before gets the category it had last time.
      Choosing one yourself always wins.
    - The suggestion works offline and in the household's language. When it isn't sure, it leaves the
      expense without a category.

### Changed

- Expenses has a new look, built around a paper slip like a till receipt, and shows one total: what
  you owe or are owed, in green when money comes to you and amber when you owe. Tapping it opens
  Balances, where you see each person and settle up.
    - The Exchange and Expenses show only your overall total; the Exchange door now shows the same
      figure as Expenses.
    - Balances lists each person you owe or who owes you, with Settle up.
    - On Expenses, each group is a card showing where you stand in it and who is in it; a group with
      nothing owed is stamped Settled.
    - A group's slip lists only the payments you make or receive, with Mark paid, then what was spent
      together and your share.
    - A group's "⋯" menu (name and members, archive, delete) is on its card on Expenses and on its
      slip.
    - A group's expenses are listed by month, each with its date, who paid, the amount and your share.
    - Tapping an expense or a repayment opens its own page: who shares it, what has happened to it,
      and a "⋯" menu to edit or delete it. A deleted one can still be opened and restored.
    - Adding an expense starts with the amount, set large, and you choose who paid by tapping a face.
      An equal split says what each person pays. Recording a payment works the same way.
    - On a phone, a group's Activity tab shows only the activity.
- Admin → Users now removes someone from the household instead of deleting them. A former member
  can't sign in and isn't offered anywhere new, but everything they made stays, shown as "Name
  (deleted)".
    - Balances with a former member stay in Expenses and can still be settled.
    - Notes, postcards, coupons and citations they shared stay with the other person. Their coupons
      can't be requested and their citations can't be paid, so they stop counting as waiting on you.
    - Restore brings them back. Someone who never used Exchange or Shelf can also be deleted for good.
- On a phone or tablet, a page's title is shown once, in the bar at the top, so what's on the page
  starts higher up.
    - Our Shelf adds a list with the round + button in the corner, like a list adds a thing.
    - A list's settings and delete are in its "⋯" on the Our Shelf page, no longer repeated inside the
      list.
- Everyone now puts Our Shelf's lists and their expense groups in their own order, and nobody else's
  changes. "Change order" (in a list's menu, or beside Groups on the Expenses page) opens them all
  to drag by the handle or move with the arrows.
    - Until someone changes it, lists and groups are oldest first, and anything new goes at the
      bottom. The shelf's old shared order is not kept.
    - Notes, Postcards, Citations and Coupons show how many are in Received and in Sent (or Issued) on
      their tabs, as a Shelf list does on its own. The count line above the search is gone from all of
      them, and while you search the tab counts show the matches.
    - On the History timeline, the year and its count of moments share one line, and stay in full view
      under the tabs as you scroll.
- The tabs at the top of a page (History's Timeline, Calendar, Gallery and Map, a Shelf list's
  filters, and Received and Sent in the Exchange) are now a bar under the title that stays in place
  as you scroll, with a coral line under the one you're on.
    - In an expense group, Expenses and Activity now sit above the totals.
    - Gallery's photo and video choice stays a small switch, so it doesn't look like another set of
      tabs.
- The History timeline moves more smoothly: its line draws in when you open it, fills with colour as
  you scroll through each year, and every moment rises in as it comes into view.
    - Hovering a moment highlights its dot or face on the line.

## [2.1.1] - 2026-11-27

### Fixed

- In a household of two, New group in Expenses could not be created: it kept asking you to choose
  who is in it.

## [2.1.0] - 2026-11-27

### Added

- Our Exchange has a new door, Expenses, for money the household shares. Add what someone paid, pick
  who it was for, and the page keeps track of who owes whom.
    - Make a group for a trip or for something ongoing like groceries; General is there from the start
      and holds everyone.
    - Split an expense equally or type each person's amount.
    - Each group shows the fewest payments that settle it, and the Expenses page adds up what you owe
      and are owed by each person across all your groups, with Settle up for each.
    - Anyone in a group can edit, delete or restore its expenses, and the group's Activity tab lists
      every change with who made it.
    - Only the people in a group see its expenses. Notifications and Home say that something was
      added, never the amount.
    - Amounts are shown in the currency of the country `GHAR_TIMEZONE` is in, or the one set by
      `GHAR_CURRENCY`. Settle both before adding expenses: changing it later relabels the amounts
      already there, and a currency with a different number of decimals also rescales them.
    - Admin → Rooms can turn Expenses off like the other entry types; it is on for homes that already
      use Exchange.

### Changed

- Postcards now sit side by side in a grid, two across on a phone and up to five on a wide screen,
  so you see many more at once.
    - The starting prompts are now for the cards people send most: Flowers, Thank you, Sorry, Happy
      birthday and Thinking of you.

### Fixed

- A new install set up from `.env.selfhost.example` started on 1.x instead of the newest version,
  and the release notes didn't say to set `GHAR_VERSION=2` to move to 2.x.
    - A new major version's notes start with the `GHAR_VERSION` change it needs.

### Security

- Ghar now runs on the latest Symfony security releases.

## [2.0.0] - 2026-11-25

### Upgrading

- Flowers in Our Exchange are now Postcards: describe any picture, have it made and send it with a
  note. Start from one of the built-in prompts or write your own, and save the prompts you want to
  use again; saved prompts are yours alone. Bouquets already sent are kept as postcards, without the
  line that said what each flower meant.
    - The picture can come from any image model, not only Cloudflare. If you used AI flower pictures,
      replace `BOUQUET_IMAGE_PROVIDER`, `CLOUDFLARE_ACCOUNT_ID`, `CLOUDFLARE_WORKERS_AI_TOKEN` and
      `CLOUDFLARE_AI_IMAGE_MODEL` with `IMAGE_AI_PROVIDER`, `IMAGE_AI_URL`, `IMAGE_AI_KEY` and
      `IMAGE_AI_MODEL` before you upgrade. For Cloudflare that is `IMAGE_AI_PROVIDER=cloudflare`,
      `IMAGE_AI_URL=https://api.cloudflare.com/client/v4/accounts/<account id>/ai/run`, your token in
      `IMAGE_AI_KEY` and `IMAGE_AI_MODEL=@cf/black-forest-labs/flux-1-schnell`. DEPLOY.md lists the
      rest.
    - Until those are set, Postcards is switched off in Admin → Rooms, and the line under the switch
      says which setting is missing.
    - On Home, a waiting postcard no longer says what is in it.

### Fixed

- On Shelf, some pasted links were named with a whole "name · address · rating" line, and that line
  showed on their open button and under their title.
    - The button on an item's page now always reads "Open link".
    - A pasted link is named after the page without the site's name ("Cubbon Park", not "Cubbon Park -
      Wikipedia") and without details after a "·".
    - A page that doesn't say what it is, or can't be reached, is named from its link: a map link to
      Lalbagh Botanical Garden is "Lalbagh Botanical Garden". The name can always be changed.
    - Places already saved with the long line under their title show the site instead.

## [1.5.1] - 2026-11-25

### Changed

- Adding to a Shelf list has one field for links now. Paste a map link there and the place's name
  and picture fill in on their own, and the item's button opens the map.
    - The separate Where and Address fields are gone, along with the place line on cards and pages.
    - Places you saved before keep where they are: a place with only a map pin now links to that spot
      on Google Maps, and its address, place name or a second map link moves into its notes.
    - Links from more sites now come with their own name and picture.

## [1.5.0] - 2026-11-24

### Fixed

- On the Timeline, a moment with only a video showed no picture on its card, and tapping a card's
  picture did nothing.
    - A video now shows on its card with a play mark.
    - Tapping the picture opens the photo or video full screen, as it does inside the moment.

### Security

- Ghar now runs on the latest security releases of Laravel, Node.js, PostgreSQL and Valkey.
    - Self-hosted installs pick up the new PostgreSQL and Valkey images on the next `docker compose
pull`.

## [1.4.2] - 2026-11-22

### Fixed

- On a wide screen, a Shelf item's page left its details stranded under the picture, with the person
  who added it squeezed in beside it, and the rows under New this week on Home ran their face and
  time right to the edge.
    - A Shelf item's page puts the picture on the left and its details, who added it and the buttons
      on the right when there is room, and stacks them on a phone.
    - The Profile and Password pages no longer carry links to each other; the Settings menu gets you
      to both, as it does for every other settings page.

## [1.4.1] - 2026-11-22

### Fixed

- On an install that didn't set `QUEUE_CONNECTION`, a large photo could run out of memory while its
  sizes were made, and upgrading to 1.4.0 could stop partway: Settings → Appearance then said
  "Couldn't update that" for every choice.
    - Photo sizes are now always made in the background, where large photos have the memory they need.
      Restarting after the upgrade finishes the update.

## [1.4.0] - 2026-11-22

### Added

- After you send or resend an invite, Admin → Invites shows the invite link with a Copy link button,
  so you can pass it on yourself as well as by email.
- Ghar has a dark look. Everyone picks Light, Dark or the same as their device in Settings →
  Appearance, and it starts on the device's setting.
    - At night the rooms, the map and the sign-in page all turn warm and dim; photos keep their white
      borders.
- Our History has a Map tab that shows every moment with a picked place. Tap a pin to open the
  moment, or choose from the moments at a place you've been to more than once.
    - A list of the places sits under the map and works without it.
    - The map is drawn in the app's own colours: warm paper land, soft blue water and sage parks.
    - The map's tiles come from OpenFreeMap through your own server, so nobody's address reaches the
      tile host. `MAP_TILES_URL` points it at another host.
- A moment's Location field searches OpenStreetMap when no Google Maps key is set, and you can
  always keep what you typed as the place when it isn't on a map.
    - Searches are sent from the server, so the search service never sees who typed them. `PHOTON_URL`
      points it at your own Photon server instead of `photon.komoot.io`.
- Two-step sign-in: under Settings → Two-step sign-in, anyone can make signing in ask for a code
  from an authenticator app as well as their password.
    - Recovery codes sign you in if you lose your phone; each works once, and you can make new ones.
    - Admin → Users shows who has it on.
    - If someone loses both, `php artisan ghar:two-factor-off <email>` turns it off for them.

### Changed

- The account menu now holds just Settings, Admin settings (for admins) and Sign out, on phones and
  computers alike. Settings and Admin settings each open a page listing what's inside.
    - Back from Profile, Password or Notifications returns to Settings; back from an admin page
      returns to Admin settings.
- A moment's Location field always searches OpenStreetMap, and Ghar no longer uses Google Maps, so
  `GOOGLE_MAPS_API_KEY` does nothing and can be removed.
    - Places picked through Google before this keep their name, address and coordinates.
    - Google's terms don't let a place found through Google be stored for good or shown on another
      map, which a family history and the coming map view both need.
- On a phone, the preview on each Our Shelf list is a little taller, the same height as the previews
  in Our Exchange.
    - An invalid role on the admin Invitations and Edit user pages is outlined like every other field
      that needs fixing.
- A list on Our Shelf now opens on the things you haven't got to yet, like To watch or To read. If
  nothing is left to do, it opens on everything.
    - Ticking something off there says which tab it moved to, with Undo.

### Fixed

- On an iPhone, the Birthday field on your profile and on an admin's edit page for someone ran off
  the right edge of the screen.
- On Our History's Calendar, tapping a day with more than one moment showed "Something broke"
  instead of the list of that day's moments.
- Opening Our History on an iPhone drew a box around the page title.
- A few things looked off and now don't.
    - Home's "Needs you" count was a little hard to read on the light background.
    - Password fields on the sign-in pages showed two focus rings at once.
    - A "Discard?" question over an open sheet left the sheet bright behind it.
    - A Shelf item with both a link and a place showed two filled buttons; only the link is filled
      now.
    - An empty Shelf list shows its own icon, in ink, instead of a coral heart.
- Choosing another sort or filter turned its round button into a wide one that pushed onto a line of
  its own, on Our History, Our Shelf and Our Exchange.
    - The button stays the same size whatever is chosen; a small dot on it shows the list isn't in its
      usual order.
    - Switching between Timeline, Calendar and Gallery, or between tabs in Our Exchange, now slides
      the highlight across like the other tab switchers.

### Security

- Changing or resetting your password now signs you out on every other device, and any password
  reset link sent before the change stops working.

## [1.3.0] - 2026-11-21

### Added

- Every page now has a "back to the top" button once you've scrolled a long way down, just above the
  add button, or in its place where a page has none.
- Our History sends one push each morning with whose birthday it is and what happened on this day in
  past years.
    - It arrives from 9 in the morning, in the household's time (`GHAR_TIMEZONE`), at most once a day,
      and only to people with Morning memories on in Settings → Notifications. The birthday person
      gets a happy birthday; everyone else hears whose birthday it is.
    - One memory opens that moment; several open the Timeline.
    - When you add a moment on someone's birthday, Our History asks whether it is their birthday. A
      moment linked to a birthday says so on its card, and later mornings remember it: "Meera's
      birthday, 2022".
    - The Timeline and the Calendar both start with "On this day" when something happened on today's
      date in an earlier year. A moment from 29 February shows on 28 February in other years.
- Everyone can have a profile picture, shown beside their name around the house. Without one, their
  initials sit in a soft circle instead.
    - In Settings → Profile, choose a photo, slide it into the circle and save. You can change or
      remove it there at any time. An admin can remove anyone's picture from their page in Admin →
      Users, but only you can put one up.
    - Settings → Profile also takes your birthday: the whole date, day, month and year. Once it's set
      you can change it but not clear it. An admin can set anyone's birthday from their page in Admin
      → Users.
    - Settings → Notifications has a Morning memories switch, on for everyone to start with, for Our
      History's morning push of birthdays and what happened on this day in past years.
    - `GHAR_TIMEZONE` sets where the household lives, so "today" and dates follow your clock rather
      than the server's or the phone's, down to the day a coupon runs out and the day a comment or a
      login is shown on. Dates read the way that country writes them unless `GHAR_LOCALE` says
      otherwise: the order of day and month, the month and weekday names in Our History's calendar,
      the day its weeks start on, and how long ago a comment was ("5 min ago"). See DEPLOY.md.
    - In Our Exchange, a note or bouquet shows the face of who sent it, or of everyone you sent it to,
      and the people to send to are shown with their faces.
    - In Our Shelf, each item shows the face of whoever added it.
- Everyone can react to a moment and talk about it underneath.
    - Tap ❤️ 😂 😮 😢 🙏 or 🎉 in a moment to react, and tap again to take it back. Each reaction
      shows who left it.
    - Comments are plain text, below the photos. You can delete your own; an admin can delete
      anyone's. A comment you haven't sent yet is kept if you close the moment by mistake: it asks
      first.
    - Whoever added the moment, and everyone who commented before you, gets a push when you comment.
      It says who commented on which moment, never what they wrote. Reactions send nothing.
- On Our History's Timeline, tap a year's heading to jump to any other year, even one further down
  that hasn't loaded yet.

### Changed

- The Timeline is more compact, so far more moments fit on a screen.
    - Each moment shows its date, who added it with their face, its title, a line of the story and a
      small picture. "Details" opens the rest of the story and the photos; tapping anywhere else still
      opens the moment.
    - The place field in a moment works from the keyboard: arrows to choose a suggestion, Enter to
      pick it, Escape to close the list.
    - The picker for linking things into a story groups results by kind and works with the arrow keys.
      Numbers in a search are now searched for, rather than picking a result.
- Our History now works like the other rooms: the Gallery filters by type with the same tabs as a
  Shelf list, and the count and sort sit under the tabs and scroll away with the page.
    - The Gallery's year is a menu on every screen size.
    - On a phone the Calendar's days are bigger to tap, and the month strip works with the arrow keys.
- Home now shows what needs you and what the household added this week, under today's date, instead
  of a card for each room.
    - **Needs you** pins up citations to pay, coupons someone wants to use, and unread notes and
      flowers, each on a slip pinned up by the sender's picture, with a button straight to it. Only
      the person they're for sees them.
    - **New this week** lists the moments and list items the others added.
    - Birthdays in the next two weeks appear under **Coming up**.
    - On a laptop the rooms are now in the sidebar, the same as the bottom bar on a phone.
    - Ghar has a new look throughout, the offline page included: a warm white, one easy-to-read
      typeface, and coral for anything you can press.
    - In Our History, each moment on the Timeline shows who posted it as their picture on the line,
      opens with a tap anywhere on the card instead of a Details button, shows where it happened
      beside the date, and keeps its photo as a small print. People in Our History are named by first
      name, as on Home; dates read quietly, and the Gallery's filters, a moment's reactions and the
      story's formatting buttons each fit on one line on a phone. On a phone the Calendar shows each
      day's photo and date without a clipped title.
    - In Our Shelf, each thing on a list keeps just its done button and a ⋯ menu (which now has Open
      link), a place no longer repeats its own name, people are named by first name, and a thing
      that's done says who did it, like "Loved by Asha" (its own page adds the day).
    - A list in Our Shelf can let everyone mark things for themselves: turn on "Everyone marks their
      own" in the list's settings, and Meera's "Loved" no longer counts as yours. Each thing shows who
      has marked it, and the list's tab becomes "Loved by me". Switching a list either way keeps
      everything already marked.
    - In Our Exchange, citations and coupons print in ink like real forms, stamps and badges included,
      and everyone, including the people you send to, is named by first name. What's waiting for you
      ("1 to pay") reads in dark ink rather than coral, and notes and coupon titles are written at the
      same size as the rest of the app. On a laptop the Exchange shows its four piles side by side,
      and notes and flowers sit in columns instead of one long row each.
- Titles and the Ghar name are now in a soft serif, notes, coupons and citations in Our Exchange are
  in handwriting, and the count under a room's tabs is easier to read.
- Ghar's mark, the roof over a heart, is now coral like the rest of the app, and it sits beside the
  name in the header, on the sign-in page and on the loading screen, as well as on the browser tab
  and the home-screen icon.
- A bouquet opens in the same full-screen viewer as photos in Our History, and photos open faster
  and no longer jump around while the Gallery loads.
    - Tapping a photo opens a copy sized for your screen instead of the full-size original, sharp
      enough to zoom on a large display.
    - Gallery tiles hold their square shape while they load.
    - Our History no longer loads its other tabs in the background on every visit.
    - Gallery thumbnails are sharp on high-resolution screens, while the small pictures on Timeline,
      Home and On This Day download less. Existing photos are redone in the background after the
      upgrade, and an old thumbnail can show for up to two hours until the browser lets it go.
- Our Corner is now called Our Shelf, and Our Mailbox is now Our Exchange, each with a new icon in
  the bottom bar.
    - The rooms now live at `/apps/our-shelf` and `/apps/our-exchange`. Old bookmarks, home-screen
      shortcuts and notifications that point at `/apps/our-corner` or `/apps/our-mailbox` no longer
      open anything.
    - Which rooms and kinds of mail are switched on, short links into either room, and links to Shelf
      items inside moments all carry over on upgrade.
    - The old `/apps/our-mailbox/challans` addresses from before citations were renamed are gone too.
- Sheets, menus and other controls have been rebuilt so they behave the same everywhere, and things
  now move softly when they change.
    - On a phone, swipe a sheet down to close it; on a wider screen, swipe it to the right. A sheet
      with something typed in still asks before throwing it away.
    - A page's first rows and doors settle in as it opens. Rows that load later, and pages you come
      back to, appear in place.
    - On Our Shelf, the sticker pops in when you mark something done, a thing you remove folds away
      while its Undo is showing and comes back if you undo it, and lists glide into place when you
      move one earlier or later.
    - Lists keep loading as you scroll, and if loading stops, "Try again" picks up where it left off.
    - If your device is set to reduce motion, nothing slides or rises; things only fade.
    - In Our Exchange, a citation's stamp and a coupon's tick scale in gently at the moment it is paid
      or fulfilled, and choosing flowers prints what each one means under them.
- Sort and filter buttons are now icons, so they fit on a phone: sort in every room, and the
  Gallery's type and year. A button that isn't at its usual setting also says what it is set to,
  like "2025" or "From the beginning".

### Fixed

- When a bouquet couldn't be arranged because of the flowers or the style you chose, the sheet said
  only "Could not arrange your bouquet". It now says what was wrong.
- In Our History, a Calendar day with a moment and a moment's photos showed no outline when reached
  with the keyboard.
- Next to a search box, the sort button was squeezed into an oval instead of a circle.

### Security

- The image now runs PHP 8.5.13, which closes the remote code execution and PHP-FPM holes that PHP
  fixed in its November 2026 security release.
- When Ghar fetches a pasted link for its preview, picture or map, it now also refuses a few more
  kinds of address that point inside a network rather than out to the internet, such as IPv6
  site-local and NAT64 local-use addresses.

## [1.2.0] - 2026-11-17

### Added

- Our Shelf's lists are the household's own. Anyone can make a list, with a name, an icon from the
  whole lucide set, a word for done (loved, watched, read, cooked or anything) and a heart or a
  tick. Lists can be renamed and reordered; deleting one with other people's things in it takes an
  admin.
    - The upgrade moves your songs, movies, activities and places into four lists of the same names,
      with everything kept: who added each one, who marked it done and when, pictures, links,
      addresses and coordinates.
    - Old links, notifications and the links inside History moments keep working.
- Our Shelf with no lists yet (a new install, once the room is on) suggests lists to add in one
  tap.
- Every History moment has its own address, `/apps/our-history?moment={id}`, so a link can open one
  directly.
- When the server can't be reached, Ghar shows its own offline page instead of the browser's error.
- On a phone, a bar at the bottom holds Home and each room, and a bar at the top shows where you are
  with a way back. Settings and Admin are in the account menu there.
- The admin chooses the rooms. Admin → Rooms turns Our History, Our Shelf and Our Exchange on or
  off, and turns the Mailbox's notes, flowers, citations and coupons on or off one by one. A room
  that is off disappears from Home, the phone bar and the install shortcuts, its addresses stop
  working and it sends no notifications. What was written in it is kept and comes back when it is
  turned on again.
    - Nothing to do on upgrade: an install that already has people keeps every room on.
    - A source build that disabled a room in `config/miniapps.php` chooses it in Admin → Rooms
      instead, so check that page once.
- The sidebar shows which version is running, linked to its release.

### Changed

- Back closes an open sheet or dialog instead of leaving the page, and asks before it throws away a
  draft.
- Challans are now called citations everywhere: the screens, the addresses, the database table and
  the notification tag. Old `/apps/our-exchange/challans` addresses redirect, and reference numbers
  already issued (`OC/2026/000007`) are unchanged.
    - The table is renamed when the new version starts. Back up first, as always.
- Every item in every Our Shelf list looks the same and can have a name, notes, a link, a picture
  and a place. Pasting a link to almost any page fills in its name and picture from what the page
  itself publishes; Corner no longer knows any site by name. A picture can also be pasted or
  removed. Pictures are fetched and served by your install, so browsers never contact other sites,
  and every fetch refuses addresses inside your own network.
- A place in Our Shelf is a pasted map link, coordinates or a typed name, and "Open in Maps" opens
  it in the device's maps app. Our Shelf no longer uses Google Places.
- Dates read "4 Jun 2024" everywhere.
- Error reports to Sentry or Glitchtip carry the exact version, such as `1.2.0`, instead of `1`.
- Pages open faster. A photo keeps the same link for an hour, so the browser reuses it; Home, Our
  Corner and the History tabs load the next page before you tap; and the first load is about a third
  smaller.
    - A link to a photo now lasts one to two hours instead of exactly one.
- The History link picker searches every Our Shelf list and every moment, and shows which list or
  kind of thing each result is. It keeps finding moments while Our Shelf is off. A link in a moment
  shows the linked thing's current picture, so it follows a picture that changes or goes.
- The app on a home screen takes its name from `APP_NAME`, like every other page. One that is
  already installed keeps its old name until it is installed again.
- Every response asks search engines not to index it, including redirects, photos and static files.
- A new install starts with every room off. Home tells the admin where to turn them on and tells
  everyone else that nothing is there yet.
- Ghar has one look now: sage on white, one typeface for titles and dates and one for everything
  else. Themes and the admin Theme page are gone.
- Paying a citation asks you to confirm first.
- The wording across the app and its emails is shorter and plainer, and says "moment" instead of
  "event" everywhere.
- A search that finds nothing says so and offers to clear it.
- In Our Shelf and Our Exchange, the sheets for adding, editing and writing rise from the bottom on
  any screen that has the phone layout, and slide in from the side from there up, like the rest of
  the house.

### Fixed

- After filtering, sorting or searching a list, back went to the previous filter instead of the
  previous page.
    - Going back from a thing in Our Shelf returns to the list as you had filtered it.
- The page for one thing in Our Shelf collapsed on screens between 768 and 1100 pixels wide.
- Saving a thing in Our Shelf showed "Something went wrong" even when the form already said what to
  fix, and saving a list's settings without a connection showed an error page instead of a message.
    - A problem with a field is shown beside that field only; a failed save says so in a short message
      and keeps what you entered.
- The invite, password-reset and email-change emails arrived with a class name as their subject.
- When deleting a moment, or a photo from one, failed, Our History showed two error messages at
  once, and deleting a moment without a connection showed an error page.
    - The "Delete this moment?" question closes as soon as you confirm, like every other confirmation.
- When the Timeline or the Gallery in Our History couldn't load more moments or photos, nothing said
  so and scrolling did nothing more.
    - The end of the list now says "Couldn't load more." with a Try again button, as Our Shelf and
      Our Exchange do.
    - While more is loading it reads "Loading more…".
- Adding a lot to Our Shelf could stop you sending notes, flowers, citations or coupons for a
  minute, because the two rooms shared one limit on how often you can save. Our Exchange now has its
  own.
- After "Send & write another", closing the note sheet asked whether to discard the note even when
  nothing new had been written.

## [1.1.0] - 2026-11-14

- The self-host stack keeps its cache (rate limits and the health heartbeats) in a small Valkey
  container instead of Postgres. Sessions and background jobs stay in Postgres.
- The image includes PHP's `redis` extension. A source build can use Valkey or Redis by setting
  `CACHE_STORE=redis` and `REDIS_HOST`; it stays on Postgres otherwise.

An existing install keeps working as it is. To move a self-host install to the Valkey cache,
download the new `docker-compose.selfhost.yml` before `pull` and `up -d`.

## [1.0.0] - 2026-11-13

The first public release.

- Our History: a timeline, gallery and calendar of moments, with photos and videos.
- Our Shelf: shared lists of songs, movies, places and things to do.
- Our Exchange: notes and flowers to one or more people, challans and coupons.
- Invite-only accounts with an admin role, Web Push, a home-screen app (PWA) and short links for
  NFC tags.
- Photos stay on your own disk by default, behind signed links that expire. Any S3-compatible
  bucket works instead.
- Images for amd64 and arm64 at `ghcr.io/things-varun-codes/ghar`.
