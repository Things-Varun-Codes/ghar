---
type: added
---

A member can connect an AI assistant, such as Claude or ChatGPT, to act for them: it can read and change their Shelf lists and the things on them, and add, change, comment on and react to moments in Our History. For photos and videos it gives the member a link that opens the moment ready to add them. Settings → Assistants shows the address to add and disconnects an assistant.

- Off until whoever runs the install sets `MCP_ENABLED=true` (see DEPLOY.md). claude.ai and ChatGPT need the site on public HTTPS.
- The assistant signs in as the member, two-step sign-in included, and asks them to approve it. It can do only what they can, and the household sees its changes as theirs.
- Removing a member disconnects their assistants.
