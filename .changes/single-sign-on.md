---
type: added
---

Members can sign in through the household's own identity provider (Authentik, Pocket ID, Authelia, Keycloak, Google and other OpenID Connect providers) with a second button on the sign-in page. It is off until the person running the install sets `OIDC_ISSUER`, `OIDC_CLIENT_ID` and `OIDC_CLIENT_SECRET`; DEPLOY.md's "Single sign-on" has the steps.

- It signs in to an account that already exists and never creates one. Passwords keep working.
- `OIDC_ONLY=true` turns password sign-in off, so the provider is the only way in: the sign-in page shows only its button, Settings loses Password and Two-step sign-in, and an invite finishes at the provider. Unsetting it brings passwords back as they were.
- Each member connects it, or disconnects it, under Settings → Two-step sign-in. `OIDC_LINK_BY_EMAIL=true` links a first sign-in by its verified email address instead.
- Two-step sign-in still asks for its code, unless `OIDC_ONLY` is set.
- Signing in through the provider, or connecting it, sets your name, birthday and picture here from what the provider says. What it leaves out stays as it is, and the email address is never changed. The provider's client needs the `openid`, `email` and `profile` scopes.
