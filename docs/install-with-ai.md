# Install with an AI app

For AI apps that were given this repository and asked to install the plugin. People can follow the [user guide](user-guide.md) instead.

This is a WordPress plugin. It runs on the person's WordPress site, so cloning this repository or running it on their computer does nothing useful.

## Before you start

Ask for the site's address, and whether the person is an administrator there. Then find out which of these fits:

- **You can run commands on the site's server** (SSH, or a site on this computer) and WP-CLI is there: use part A.
- **You cannot:** guide the person through part B. Never ask them for their WordPress password.

The site needs WordPress 6.9, PHP 8.0, HTTPS (a local site can do without), permalinks other than Plain, and an active WPBakery Page Builder.

## Part A: with WP-CLI

Say what you are about to install and get a yes first, because this changes the site. Run these in the WordPress folder:

```
wp plugin install mcp-adapter --activate
wp plugin install https://github.com/youngrichu/wpbakery-uncode-mcp/releases/latest/download/wpbakery-uncode-mcp.zip --activate
```

Then ask the person to open **Settings > WPBakery MCP** and click **Turn on** under **Browser sign-in**. The page tests the site from a browser and says what to change if something is in the way. Go on with part C.

## Part B: the person does it in WordPress

1. Download https://github.com/youngrichu/wpbakery-uncode-mcp/releases/latest/download/wpbakery-uncode-mcp.zip and leave it packed.
2. In WordPress, open **Plugins > Add Plugin > Upload Plugin**, choose the zip, install it and activate it. The setup page opens.
3. Click **Install MCP Adapter** if the page shows it.
4. Click **Turn on** under **Browser sign-in**.

## Part C: connect the AI app

The address is `https://SITE/wp-json/mcp/wpbakery-uncode-mcp-server`. Use the one the setup page shows if it differs.

**Claude Code:** run the first line, with a short name for the site. Ask the person to run the second in their own terminal, because it needs a browser.

```
claude mcp add --transport http --scope user NAME "https://SITE/wp-json/mcp/wpbakery-uncode-mcp-server"
claude mcp login NAME
```

**Claude Desktop, web and phone:** the person adds a custom connector with that address, as in the [user guide](user-guide.md#connect-with-claude-desktop). The site must be on the public internet.

**Other apps:** the person picks the app under **Connect an AI app** on the setup page and pastes what it shows.

The person logs in to WordPress and clicks **Allow** themselves. Do not do that for them.

## Check that it works

In a new session, ask for the list of pages with `find-pages`. It changes nothing. If the address answers with 401, the plugin is running and the sign-in is still missing. A 404 usually means the plugin or the MCP Adapter is not active, or permalinks are set to Plain.
