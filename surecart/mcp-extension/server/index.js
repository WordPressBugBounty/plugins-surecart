#!/usr/bin/env node
/**
 * Entry point Claude Desktop starts. It must run unconditionally: Claude Desktop's built-in Node
 * loads it through a wrapper, so a `require.main === module` check is false there and the relay
 * would sit idle until Claude gives up on it.
 */
'use strict';

const readline = require('readline');
const { createRelay } = require('./relay');

const {
	SURECART_MCP_URL: url,
	SURECART_USERNAME: username,
	SURECART_APP_PASSWORD: password,
} = process.env;
const log = (text) => process.stderr.write(`SureCart: ${text}\n`);

if (!url || !username || !password) {
	log(
		'the store address, username and application password are all required.'
	);
	process.exit(1);
}

log(`relaying to ${url} as ${username}`);

const { receive, close } = createRelay({
	url,
	username,
	password: password.replace(/\s+/g, ''),
	send: (message) => process.stdout.write(`${JSON.stringify(message)}\n`),
	log,
});

readline
	.createInterface({ input: process.stdin })
	.on('line', (line) => line.trim() && receive(line))
	.on('close', () => close().then(() => process.exit(0)));
