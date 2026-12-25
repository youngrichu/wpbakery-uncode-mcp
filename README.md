# MCP Tools for WPBakery + Uncode

A WordPress plugin that extends the WordPress MCP Adapter to expose WPBakery and Uncode actions as MCP tools. This lets Codex, Claude Code, Claude Desktop, and other MCP clients read and modify page builder content programmatically.

## What This Gives You (v1)

- Create pages/posts with WPBakery shortcode content
- Read raw and rendered page content
- Replace/append/prepend page content
- Build shortcode strings from structured inputs
- Insert or remove shortcodes in page content
- List all shortcode tags used in a page
- Read and update Uncode post meta (`_uncode_*`, `uncode_*`)
- Read and update Uncode Theme Options (including custom CSS/JS)
- Compose a ready-made hero section in one call

## Requirements

- WordPress `6.9+`
- PHP `8.0+`
- [WPBakery Page Builder](https://wpbakery.com/) active
- [WordPress MCP Adapter](https://github.com/WordPress/mcp-adapter) active
- WordPress Abilities API (`wp_register_ability`) available (WP 6.9+)

## Install

1. Download the [latest zip](https://github.com/youngrichu/wpbakery-uncode-mcp/releases/latest/download/wpbakery-uncode-mcp.zip).
2. In WordPress, open `Plugins > Add Plugin > Upload Plugin`, choose the zip and activate it. The setup page opens.
3. If the MCP Adapter is missing, click **Install MCP Adapter**.
4. Click **Turn on** under Browser sign-in, then run the lines it shows for Claude Code.

New versions show up under `Dashboard > Updates`. Connections are kept. WordPress asks GitHub for them and does not send your site's address along. From a version before 0.10.0, upload the new zip once and choose **Replace current with uploaded**.

On WordPress multisite, activate this plugin for the whole network. Logins are shared between the sites, and the plugin has to be active everywhere to limit them.

## Connect an AI app

1. Open `Settings > WPBakery MCP`.
2. Pick your app and click **Connect**. The page creates a login, tests it and shows what to paste into the app. It is shown only once.
3. Paste it, then restart the app.

| App | What you get |
|---|---|
| Claude Code | A `claude mcp add` command. Run it in the folder where you work on that site |
| Claude Desktop / web | Steps for a custom connector. The site must be public, on HTTPS and the standard port |
| Cursor | JSON for `.cursor/mcp.json` |
| Codex | TOML for `~/.codex/config.toml` |
| WP Hub | A code to paste into WP Hub, for people with many sites. See below |
| Other | JSON that most apps accept |

Each site gets its own name in the app, such as `example-com`.

If the test fails, the page says why. Common causes:

- **Wordfence** switches off WordPress Application Passwords. Turn off "Disable WordPress application passwords" under All Options > Brute Force Protection.
- **A staging password** in front of the site. Tick the box on the page and enter it. It is not saved.
- **A host that removes the `Authorization` header.** The page switches to `X-WP-Authorization` by itself.

## WP Hub: many sites, one connection

WP Hub is a small program for your Mac. It shows all your sites on one page, with their status and what AI apps changed, and gives AI apps one connection that reaches every site. It needs Node.js 20 or newer and is not part of the plugin that goes on sites.

1. Run `node hub/hub.mjs install`. It copies itself to `~/Library/Application Support/WP Hub/` and opens the page. Run it again to update.
2. On the page, open **Connect your AI apps** and follow the steps for your app, once per app.
3. On each site, open `Settings > WPBakery MCP`, choose **WP Hub**, click **Connect** and paste the code into the page.

To open the page later: `node ~/Library/Application\ Support/WP\ Hub/hub.mjs page`. AI apps do not need the page to be open.

- Every edit has to name its site. If you do not say which, the AI is told to ask.
- Logins are kept in the Mac keychain, and each is sent only to its own site.
- Tools that are off by default are not offered through the hub.
- If tools change in the plugin, run `UPDATE_HUB_TOOLS=1 tests/run-site-tests.sh hub-tools`. Test the hub with `node --test tests/hub/*-test.mjs`.

## What a connection can do

- It works as the administrator who clicked Connect, with every tool that is on in the Tools tab.
- It is a WordPress Application Password that works only on this plugin's address, not on the rest of the WordPress API or XML-RPC.
- AI apps are told to warn you and get a yes before changing the whole site or publishing. This is guidance to the AI, not a block. Snapshots and undo are the safety net.
- **Disconnect** stops it at once. Deactivating the plugin removes every connection; updating does not. Deactivate the plugin before deleting its files by hand, or its logins stay behind without the limit.

## Set up by hand

`Set up by hand` on the same page builds the same text from an Application Password you made yourself. Such a password works on all of WordPress, not only this plugin.

Address: `https://your-site.com/wp-json/mcp/wpbakery-uncode-mcp-server`

Apps that can only start a local program can use the included proxy:

```json
{
  "mcpServers": {
    "example-com": {
      "command": "node",
      "args": ["/path/to/wp-content/plugins/wpbakery-uncode-mcp/bin/mcp-proxy.mjs"],
      "env": {
        "WP_URL": "https://your-site.com",
        "WP_USERNAME": "admin",
        "WP_APP_PASSWORD": "xxxx xxxx xxxx xxxx xxxx xxxx"
      }
    }
  }
}
```

## MCP Tools

- `wpbakery-uncode-mcp/get-content-tree`
- `wpbakery-uncode-mcp/apply-content-ops`

A fresh install leaves `build-shortcode`, `insert-shortcode`, `remove-shortcode`, `list-shortcodes`, `update-page-content`, `get-wpbakery-inner-api-status`, `update-wpbakery-element-param`, `set-wpbakery-element-visibility`, and `set-wpbakery-output-debug` off until they are enabled on the Tools tab.

- `wpbakery-uncode-mcp/create-page`
- `wpbakery-uncode-mcp/find-pages`
- `wpbakery-uncode-mcp/copy-page`
- `wpbakery-uncode-mcp/find-sections`
- `wpbakery-uncode-mcp/insert-section`
- `wpbakery-uncode-mcp/find-media`
- `wpbakery-uncode-mcp/add-media`
- `wpbakery-uncode-mcp/set-featured-image`
- `wpbakery-uncode-mcp/get-menus`
- `wpbakery-uncode-mcp/update-menu`
- `wpbakery-uncode-mcp/set-menu-location`
- `wpbakery-uncode-mcp/undo-menu-change`
- `wpbakery-uncode-mcp/set-page-layout`
- `wpbakery-uncode-mcp/get-page`
- `wpbakery-uncode-mcp/publish-page`
- `wpbakery-uncode-mcp/discard-page-changes`
- `wpbakery-uncode-mcp/undo-last-publish`
- `wpbakery-uncode-mcp/list-changes`
- `wpbakery-uncode-mcp/list-theme-settings`
- `wpbakery-uncode-mcp/update-theme-settings`
- `wpbakery-uncode-mcp/update-page-content`
- `wpbakery-uncode-mcp/build-shortcode`
- `wpbakery-uncode-mcp/insert-shortcode`
- `wpbakery-uncode-mcp/remove-shortcode`
- `wpbakery-uncode-mcp/list-shortcodes`
- `wpbakery-uncode-mcp/get-wpbakery-inner-api-status`
- `wpbakery-uncode-mcp/list-wpbakery-elements`
- `wpbakery-uncode-mcp/get-wpbakery-element-definition`
- `wpbakery-uncode-mcp/update-wpbakery-element-param`
- `wpbakery-uncode-mcp/set-wpbakery-element-visibility`
- `wpbakery-uncode-mcp/set-wpbakery-output-debug`
- `wpbakery-uncode-mcp/get-uncode-meta`
- `wpbakery-uncode-mcp/update-uncode-meta`
- `wpbakery-uncode-mcp/get-theme-options`
- `wpbakery-uncode-mcp/update-theme-options`
- `wpbakery-uncode-mcp/update-theme-css-js`
- `wpbakery-uncode-mcp/discover-theme-option-keys`
- `wpbakery-uncode-mcp/get-theme-option-path`
- `wpbakery-uncode-mcp/update-theme-option-path`
- `wpbakery-uncode-mcp/upsert-theme-css-block`
- `wpbakery-uncode-mcp/update-navigation-style`
- `wpbakery-uncode-mcp/update-menu-layout`
- `wpbakery-uncode-mcp/update-megamenu-visuals`
- `wpbakery-uncode-mcp/update-menu-cta-settings`
- `wpbakery-uncode-mcp/update-logo-settings`
- `wpbakery-uncode-mcp/update-logo-links`
- `wpbakery-uncode-mcp/sync-logo-variants`
- `wpbakery-uncode-mcp/validate-theme-mapping`
- `wpbakery-uncode-mcp/apply-brand-setup`
- `wpbakery-uncode-mcp/apply-style-presets`
- `wpbakery-uncode-mcp/preview-preset-impact`
- `wpbakery-uncode-mcp/export-theme-options-diff`
- `wpbakery-uncode-mcp/restore-last-snapshot`
- `wpbakery-uncode-mcp/run-theme-ops-batch`
- `wpbakery-uncode-mcp/update-header-layout`
- `wpbakery-uncode-mcp/update-footer-layout`
- `wpbakery-uncode-mcp/update-global-typography`
- `wpbakery-uncode-mcp/create-theme-options-snapshot`
- `wpbakery-uncode-mcp/list-theme-options-snapshots`
- `wpbakery-uncode-mcp/restore-theme-options-snapshot`
- `wpbakery-uncode-mcp/compose-hero-section`

## Browser sign-in

People can connect an AI app with only the address of the site: they log in to WordPress and click Allow. It is off until an administrator turns it on under Settings > WPBakery MCP.

- Anyone who can edit pages may sign in. The app can do only what that account can do, and this is checked on every request.
- Needs HTTPS and permalinks other than Plain. The web server must let WordPress answer `/.well-known/` and pass on the `Authorization` header. Turning it on checks this.
- A sign-in ends when it is disconnected, unused for 90 days, or when the person's password changes. Turning browser sign-in off, or deactivating the plugin, ends all of them.
- Sign-ins are listed under Connections, and on each person's own profile page.
- It follows the MCP authorization rules of 2026-07-28 (OAuth 2.1 with PKCE, client ID metadata documents, and dynamic registration for older apps). Only hashes of tokens are stored.
- Tested with Claude Code. Claude Desktop, web and phone have not been tested yet, and neither have other apps.
- It does not work on a site behind a staging password. Use the Connect button there.

## Building pages

- `find-pages` and `copy-page` cover pages, posts, portfolio items and Content Blocks. A copy is a separate draft.
- `find-sections` lists templates saved in WPBakery and, when the Uncode Wireframes plugin is active, its Wireframes. Wireframes carry image, menu and form numbers from Uncode's own site. `insert-section` removes them and lists what has to be set.
- `add-media` takes JPG, PNG, GIF, WebP, AVIF and SVG from a web address, or through WP Hub from a file on your Mac. Scripts, links and outside files are removed from SVGs. An image is public as soon as it is added.
- `publish-page` first lists leftover sample text, sample or missing images and links to `#`, and publishes only after you say so. On a live page it lists only what is new.
- There are no tools for deleting pages or images. Do that in WordPress.

## Menus, headers and footers

- Menus have no draft in WordPress, so a change is live at once. `update-menu` and `set-menu-location` therefore show before and after first, and save only on a second call with the code they returned. That call is refused if the menu changed in between.
- Only the named items are written. Icons, mega menus and other Uncode settings on the rest stay as they are.
- `undo-menu-change` goes back up to 10 AI changes, and stops if someone has edited the menu since.
- Drafts cannot be linked from a menu. Removing an item never removes its page.
- `set-page-layout` gives one page its own header, menu or footer. On a live page it waits for `publish-page`.
- Uncode can also give each kind of page its own menu in the theme settings. That wins over the Primary Menu place, and the tools say so.

## Drafts, publishing and undo

- `create-page` always makes a draft.
- Edits to a live page go to a waiting copy with a preview link. Visitors see no change until `publish-page` is called.
- `publish-page` stops if someone changed the live page in the meantime. `discard-page-changes` drops the waiting copy.
- `undo-last-publish` puts the page back to how it was before the last publish, up to ten times. It stops if the page was changed since. Saving an AI-made page in the WPBakery editor for the first time counts as a change, because Uncode adds its default page settings.
- Theme options have no draft. `update-theme-settings` changes the whole site at once, after saving a snapshot. `restore-last-snapshot` reverses it.

## Change log

`Settings > WPBakery MCP > Changes` lists what AI apps changed: when, through which connection, on which page or setting, and whether it is a draft, waiting, live, undone or restored. `list-changes` gives an AI app the same list.

- The last 500 changes are kept. Any administrator can see them.
- Settings keep their old and new values, cut at 200 characters. Page edits keep only how many there were.
- Settings that look like keys or passwords are listed without their values.
- Edits people make in wp-admin are not listed.
- Deleting the plugin deletes the log. Turning it off does not.

## Theme settings

`list-theme-settings` reads Uncode's own list, by section (as in Theme Options) or search text, with allowed choices. `update-theme-settings` refuses unknown names and invalid values. Older tools that relied on guessed names, such as `update-menu-layout`, are off by default.

## Tests

- To release: raise both version numbers in the main file, add a part to `CHANGELOG.md`, merge and push `main`. `node bin/release.mjs` checks and builds everything, and `node bin/release.mjs publish` puts it on GitHub, where sites find it.
- `for t in tests/*-smoke.php; do php "$t"; done` needs no WordPress. Neither does `node tests/client-setup-test.cjs`.
- `tests/run-site-tests.sh` runs inside a local Uncode site through WP-CLI. Set `MCP_TEST_WP` to your `wp` command. It refuses to run unless `WP_ENVIRONMENT_TYPE` is `local`.

## Notes for Uncode

- Uncode-specific tools intentionally restrict writable meta keys to `uncode_` and `_uncode_` prefixes.
- This keeps remote MCP mutations scoped to theme-related options and reduces accidental global/meta corruption.
- Theme Options tools require `manage_options` capability and can auto-detect common option stores (`uncode_theme_options`, `ot_options`, `uncode_options`).

## Suggested Theme Options Workflow

1. Call `list-theme-settings` to find the setting, then `update-theme-settings` to change it.
2. Use `get-theme-option-path` to inspect the exact nested value before changing it.
3. Use `update-theme-option-path` for targeted nested changes (set `create_missing=true` only when needed).
4. Use `upsert-theme-css-block` for CSS sections you want to maintain over time without overwriting everything.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
