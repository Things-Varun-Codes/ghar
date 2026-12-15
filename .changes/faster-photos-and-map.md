---
type: changed
---

Pages with photos and the map load faster, and use less data when you come back to them.

- Browsers keep avatars and the smaller copies of photos for a day instead of an hour. A copied link to one of these now works for up to two days. Links to originals, videos, postcard pictures and receipts still stop within two hours.
- Map tiles are kept on the server for a month, up to 64 MB, so a second device or person gets them without another trip to the map host.
- Ghar's own scripts and styles are sent compressed, about a third of the size, even without a proxy in front that does it.
- With photos in an S3 bucket, the timeline and gallery spend less time signing links.
