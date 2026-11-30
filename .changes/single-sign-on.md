---
type: added
---

Members can sign in through the household's own identity provider (Authentik, Pocket ID, Authelia, Keycloak, Google and other OpenID Connect providers) with a second button on the sign-in page. It is off until the person running the install sets `OIDC_ISSUER`, `OIDC_CLIENT_ID` and `OIDC_CLIENT_SECRET`; DEPLOY.md's "Single sign-on" has the steps.

- It signs in to an account that already exists and never creates one. Passwords keep working.
- Each member connects it, or disconnects it, under Settings → Two-step sign-in. `OIDC_LINK_BY_EMAIL=true` links a first sign-in by its verified email address instead.
- Two-step sign-in still asks for its code.
