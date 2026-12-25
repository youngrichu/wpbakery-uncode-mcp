// Needs no WordPress: node tests/client-setup-test.cjs
const assert = require('node:assert');
require('../assets/client-setup.js');
const { build, desktopProblem } = globalThis.wumcpSetup;

const headers = { Authorization: 'Basic c2VydmVy', 'X-WP-Authorization': 'Basic dXNlcjpwYXNz' };
const site = { name: 'example-com', endpoint: 'https://example.com/?rest_route=/mcp/wpbakery-uncode-mcp-server', headers };

const command = build('claude-code', site).text;
assert(command.startsWith('claude mcp add --transport http example-com "https://example.com/?rest_route='), command);
assert(command.includes('--header "Authorization: Basic c2VydmVy"') && command.includes('--header "X-WP-Authorization: Basic dXNlcjpwYXNz"'));
assert(!command.includes('\n'), 'one line, so it pastes into any terminal');

assert.deepStrictEqual(JSON.parse(build('cursor', site).text), { mcpServers: { 'example-com': { url: site.endpoint, headers } } });
assert.deepStrictEqual(JSON.parse(build('other', site).text).mcpServers['example-com'], { type: 'http', url: site.endpoint, headers });

const codex = build('codex', site).text;
assert(codex.includes('[mcp_servers.example-com]') && codex.includes(`url = "${site.endpoint}"`));
assert(codex.includes('http_headers = { "Authorization" = "Basic c2VydmVy", "X-WP-Authorization" = "Basic dXNlcjpwYXNz" }'));

const code = build('hub', { ...site, settings: 'https://example.com/wp-admin/x' }).text;
assert(/^wphub1_[\w-]+$/.test(code), code);
assert.deepStrictEqual(JSON.parse(Buffer.from(code.slice(7), 'base64url')), { ...site, settings: 'https://example.com/wp-admin/x' });

const desktop = build('claude-desktop', site).text;
assert(desktop.includes(site.endpoint) && desktop.includes('"Authorization (no prefix)" and paste this as the key:\n   Basic c2VydmVy') && desktop.includes('Basic dXNlcjpwYXNz'));
assert.throws(() => build('nope', site));

for (const bad of ['http://example.com/', 'https://example.com:8443/', 'https://localhost/', 'https://shop.test/', 'https://192.168.1.5/', 'https://10.0.0.1/', 'https://172.20.0.1/', 'https://127.0.0.1/']) {
	assert(desktopProblem(bad), bad);
}
for (const good of ['https://example.com/wp-json/x', 'https://172.217.1.1/', 'https://example.com:443/']) {
	assert.strictEqual(desktopProblem(good), '', good);
}
const plain = build('claude-code', { ...site, headers: {} });
assert(plain.text.endsWith('rest_route=/mcp/wpbakery-uncode-mcp-server"') || !plain.text.includes('--header'), plain.text);
assert(plain.intro.includes('/mcp'));
const signIn = build('claude-desktop', { ...site, headers: {} }).text;
assert(signIn.includes(site.endpoint) && signIn.includes('"Allow"') && !signIn.includes('API key'));
console.log('client-setup-test: ok');
