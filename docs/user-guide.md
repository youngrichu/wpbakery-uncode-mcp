# User guide

How to connect Claude to a WordPress site and edit it by asking. You need no technical knowledge. If the plugin is not on the site yet, an administrator does [the setup](#set-up-a-site) first.

- [Connect with Claude Desktop](#connect-with-claude-desktop)
- [Edit your site](#edit-your-site)
- [Publish and undo](#publish-and-undo)
- [Add another site](#add-another-site)
- [Disconnect](#disconnect)
- [If something goes wrong](#if-something-goes-wrong)
- [Set up a site](#set-up-a-site) (administrators)
- [Connect with Claude Code](#connect-with-claude-code)

## Connect with Claude Desktop

You do this once for each site. No Claude Desktop? Use [claude.ai](https://claude.ai) in your browser. The steps are the same, and a site you add in one is there in the other.

You need:

- Your own WordPress login for the site, as an Editor or Administrator.
- The site's Claude address. An administrator finds it under **Settings > WPBakery MCP**. It looks like this, with your own site in place of `example.com`:

  `https://example.com/wp-json/mcp/wpbakery-uncode-mcp-server`

Then:

1. In Claude, open **Plugins** in the sidebar. In some versions it is **Customize**, then **Connectors**.
2. Click **+ Add**, then **Add custom connector**.
3. Paste the address and click **Continue**.
4. Give it the name of your site. For **Sign-in method**, choose **OAuth**. Click **Add**.
5. Click **Connect**. Your browser opens.
6. Log in to WordPress as you always do.
7. Check the app's name and your own name on the page, then click **Allow**.

![The page in the browser, with an Allow and a Cancel button](images/allow.png)

The picture shows Claude Code. With Claude Desktop, the page says you will return to claude.ai.

**On a Team or Enterprise plan**, an owner adds the connector first, under **Organization settings > Connectors**. You then find it on your own Connectors page and only have to click **Connect**.

## Edit your site

1. Start a new chat.
2. Click **+** in the message box, open **Connectors** or **Plugins**, and check that your site is switched on.
3. Say what you want, and on which page.

Some examples:

- "Find the Contact page and change the opening hours to 9 to 6."
- "Make a page called Services that looks like the About page. Here is the text: ..."
- "Replace the photo at the top of the Team page with this one: https://..."
- "Add the Services page to the main menu, after About."

Claude may ask before it uses a tool. Read what it wants to do before you allow it.

To use a photo from your computer, add it to the WordPress media library first, then tell Claude its name.

## Publish and undo

| What you change | When visitors see it |
|---|---|
| A new page | After you say "publish it". Until then it is a draft. |
| A page that is already live | After you say "publish it". Until then the change waits in a copy, and visitors see the old page. |
| Menus and theme settings | At once. Claude is told to show you the change and wait for your yes. |

Ask for the preview link and look at the page before you publish.

To go back, ask Claude: "undo the last publish of the Contact page", "undo the menu change" or "restore the theme settings from before". Only administrators can change menus and theme settings.

Administrators can see what AI apps changed under **Settings > WPBakery MCP > Changes**.

## Add another site

Follow the same steps with the other site's address, and give the connector that site's name. In a chat, switch on only the site you are working on, so Claude cannot mix them up.

On Claude's Free plan you can add one custom connector. For more sites you need a paid plan, or Claude Code.

## Disconnect

In WordPress, open your **Profile** and click **Disconnect** under **AI apps**. Claude loses access at once. You can then remove the connector in Claude too.

Access also ends when you change your WordPress password, or after 90 days without use. To get it back, click **Connect** or **Reconnect** in Claude and log in again.

## If something goes wrong

| What you see | What to do |
|---|---|
| Claude cannot reach the site | Check the address for typing mistakes. The site must be on the public internet with HTTPS. Claude Desktop cannot reach a site on your own computer or behind a staging password. If the address is right, the host's firewall may be blocking Claude. The host can allow [Anthropic's addresses](https://platform.claude.com/docs/en/api/ip-addresses). |
| "Your account cannot edit pages" | Ask an administrator to make you an Editor. |
| You are logged in to WordPress as the wrong person | Click **Log in as someone else** on the page with the Allow button. |
| "This page was open too long" | Click **Connect** in Claude again. |
| Claude does not use your site in a chat | Check that the connector is switched on in that chat, and name the site in your message. |
| Claude says it cannot change the menu or theme settings | Your account needs to be an Administrator for that. |

## Set up a site

For administrators, once for each site.

1. Download the [plugin zip](https://github.com/youngrichu/wpbakery-uncode-mcp/releases/latest/download/wpbakery-uncode-mcp.zip). Do not unpack it. Safari may unpack it by itself, so use another browser there.
2. In WordPress, open **Plugins > Add Plugin > Upload Plugin**, choose the zip, install it and activate it. The setup page opens.
3. If the page shows **Install MCP Adapter**, click it.
4. Under **Browser sign-in**, click **Turn on**. The page tests your site first. If something is in the way, it says what to change.
5. Copy the address under **Claude Desktop / web** and send it to the people who will edit the site, with a link to this guide.

Everyone uses their own WordPress account, so you never share a password. Claude can do only what that account can do.

New versions show up under **Dashboard > Updates**. To find the setup page later, open **Settings > WPBakery MCP**.

If the site is behind a staging password, or you use another AI app, use the **Connect** button on the same page. The [reference](reference.md#the-connect-button) explains it.

## Connect with Claude Code

Claude Code is for people who work in a terminal. It also reaches sites on your own computer. Copy the two lines from the setup page, or put your own site in these:

```
claude mcp add --transport http --scope user example-com "https://example.com/wp-json/mcp/wpbakery-uncode-mcp-server"
claude mcp login example-com
```

The browser opens. Log in to WordPress and click **Allow**. The site is then there in every folder. For another site, run both lines again with its address and a new name.
