---
type: changed
---

Signing in through your identity provider now brings your name, birthday and picture with it. Each sign-in through the provider, and Connect under Settings → Two-step sign-in, sets them from what the provider says; what it leaves out stays as it is, and the email address is never changed.

- Ghar now asks the provider for the `profile` scope as well as `openid` and `email`. If your provider lists the scopes a client may ask for (Authelia does), add `profile` to Ghar's client, or single sign-on stops working after the upgrade.
