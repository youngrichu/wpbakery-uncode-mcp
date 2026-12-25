# MCP Tools for WPBakery + Uncode

Edit a WordPress site built with WPBakery and Uncode by telling an AI app what you want. The plugin works with Claude Desktop, Claude Code and other apps that support MCP.

- Change what is on pages, posts and portfolio items.
- Build a new page from one you already have, a saved template or an Uncode Wireframe.
- Change menus and Uncode theme settings, or give one page its own header and footer.
- See what AI apps changed, and undo it.

Page changes wait in a draft or a copy until you publish. Menus and theme settings have no draft in WordPress, so the AI is told to show the change and get a yes first.

> **For AI apps asked to install this:** follow [docs/install-with-ai.md](docs/install-with-ai.md).

## What you need

- WordPress 6.9 or newer and PHP 8.0 or newer.
- WPBakery Page Builder. The copy that comes with Uncode is fine. Without Uncode, only the WPBakery tools are useful.
- The free [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/) plugin. The setup page installs it for you.
- For browser sign-in: HTTPS, and permalinks set to anything except Plain.

## Install

1. Download the [latest zip](https://github.com/youngrichu/wpbakery-uncode-mcp/releases/latest/download/wpbakery-uncode-mcp.zip). Do not unpack it. Safari may unpack it by itself, so use another browser there.
2. In WordPress, open **Plugins > Add Plugin > Upload Plugin**, choose the zip, install it and activate it. The setup page opens.
3. If the page shows **Install MCP Adapter**, click it.
4. Under **Browser sign-in**, click **Turn on**.

The page then shows the address to give to Claude. The [user guide](docs/user-guide.md) covers the rest in plain steps.

**Or ask your AI app:** give it this page's address and say "help me install this on my site". It can guide you, and does more by itself if it has access to the server. You still log in and click **Allow** yourself.

**Updates** show up under **Dashboard > Updates**, and connections are kept. If your version is older than 0.10.0, upload the new zip once and choose **Replace current with uploaded**. WordPress asks GitHub for new versions and does not send your site's address along.

**Multisite:** activate the plugin for the whole network. Logins are shared between the sites, and the plugin has to be active everywhere to limit them.

## Documentation

- [User guide](docs/user-guide.md): connect Claude, edit your site and fix common problems.
- [Install with an AI app](docs/install-with-ai.md): steps written for the AI.
- [Reference](docs/reference.md): the Connect button, other apps, WP Hub, every tool, tests and releases.
- [Changelog](CHANGELOG.md)

## What has been tested

- claude.ai in a browser, on a live site. Claude Desktop and the phone apps use the same connectors, but have not been tried themselves.
- Claude Code on a Mac, on WordPress 6.9 and 7.1.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
