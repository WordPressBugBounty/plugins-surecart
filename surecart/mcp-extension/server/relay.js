/**
 * SureCart for Claude Desktop: relays MCP messages between Claude (stdio) and the store's MCP
 * endpoint (HTTP), signed in with a WordPress application password.
 *
 * No dependencies: Claude Desktop runs this on its bundled Node.js, which has fetch built in.
 */
'use strict';

const PROTOCOL_HEADER = 'MCP-Protocol-Version';
// Claude cancels a request it hears nothing about for two minutes, with no reason given; a stalled
// connection must fail well before that so the user sees why.
const TIMEOUT_MS = 30000;
const SESSION_HEADER = 'Mcp-Session-Id';

/**
 * Whether the password may travel to this address: HTTPS anywhere, plain HTTP only to a local
 * development host. WordPress applies the same rule before it lets anyone create the password.
 *
 * @param {string} address The store's MCP endpoint.
 * @return {boolean} Whether it is safe to sign in there.
 */
const isSecureEndpoint = (address) => {
	try {
		const { protocol, hostname } = new URL(address);

		return (
			'https:' === protocol ||
			('http:' === protocol &&
				(['localhost', '127.0.0.1', '[::1]'].includes(hostname) ||
					/\.(localhost|local|test)$/.test(hostname)))
		);
	} catch (error) {
		return false;
	}
};

/**
 * A relay bound to one store.
 *
 * @param {Object}   options
 * @param {string}   options.url      The store's MCP endpoint.
 * @param {string}   options.username WordPress username.
 * @param {string}   options.password Application password.
 * @param {Function} options.send     Writes one message back to Claude.
 * @param {Function} options.log      Writes a line to Claude Desktop's MCP log.
 * @param {Function} [options.fetch]  Injected in tests.
 */
const createRelay = ({
	url,
	username,
	password,
	send,
	log,
	fetch = global.fetch,
}) => {
	const auth = `Basic ${Buffer.from(`${username}:${password}`).toString(
		'base64'
	)}`;
	const secure = isSecureEndpoint(url);
	let session = null;
	let protocol = null;
	const handshake = {}; // replayed when the store forgets the session

	const failure = (message, status) => {
		if (401 === status || 403 === status) {
			return 'WordPress rejected the username or application password. Create a new application password in SureCart → Settings → AI Assistants and update it in this extension’s settings.';
		}

		return `The store could not be reached (${
			status || 'network error'
		}): ${message}`;
	};

	// A response is plain JSON, or a short SSE stream. Each SSE event is one message, its `data:`
	// lines joined; events with no data (keepalives, comments) carry none.
	const replies = async (response) => {
		const text = await response.text();

		if (!text.trim()) {
			return [];
		}

		if (
			(response.headers.get('content-type') || '').includes(
				'text/event-stream'
			)
		) {
			return text
				.split(/\r?\n\r?\n/)
				.map((event) =>
					event
						.split(/\r?\n/)
						.filter((line) => line.startsWith('data:'))
						.map((line) => line.slice(5).replace(/^ /, ''))
						.join('\n')
				)
				.filter((data) => data.trim())
				.map((data) => JSON.parse(data));
		}

		return [JSON.parse(text)];
	};

	// Sends one message and reads the answer. Never throws: a failure comes back as `error`.
	const exchange = async (message) => {
		const controller = new AbortController();
		const timer = setTimeout(() => controller.abort(), TIMEOUT_MS);
		let response;

		try {
			response = await fetch(url, {
				method: 'POST',
				headers: {
					Authorization: auth,
					'Content-Type': 'application/json',
					Accept: 'application/json, text/event-stream',
					...(session ? { [SESSION_HEADER]: session } : {}),
					...(protocol ? { [PROTOCOL_HEADER]: protocol } : {}),
				},
				body: JSON.stringify(message),
				signal: controller.signal,
			});

			const messages = await replies(response);

			return !response.ok && !messages.length
				? {
						status: response.status,
						error: failure(response.statusText, response.status),
				  }
				: { status: response.status, response, messages };
		} catch (error) {
			if (controller.signal.aborted) {
				return {
					error: failure(
						`no answer from ${url} after ${
							TIMEOUT_MS / 1000
						} seconds. Check the site is running and opens in a browser on this computer`
					),
				};
			}

			if (!response) {
				return {
					error: failure(
						[error.message, error.cause?.code]
							.filter(Boolean)
							.join(' ')
					),
				};
			}

			return {
				status: response.status,
				error: failure(
					'the response was not valid JSON',
					response.status
				),
			};
		} finally {
			clearTimeout(timer);
		}
	};

	const startSession = ({ response, messages }) => {
		session = response.headers.get(SESSION_HEADER);
		protocol = messages[0]?.result?.protocolVersion || null;
	};

	// The store expires idle sessions; open a fresh one as a reconnecting client would.
	// Returns an error message, or nothing once the new session is ready.
	const reopen = async () => {
		session = null;
		protocol = null;

		const result = await exchange(handshake.initialize);

		if (result.error || !result.response.ok) {
			return (
				result.error ||
				failure(
					result.messages[0]?.error?.message || 'no new session',
					result.status
				)
			);
		}

		startSession(result);

		if (handshake.initialized) {
			await exchange(handshake.initialized);
		}
	};

	// Only a request (with an id) has someone waiting for the answer; anything else is logged.
	const reply = (message, text, code = -32603) => {
		log(text);

		if (undefined === message.id) {
			return;
		}

		send({
			jsonrpc: '2.0',
			id: message.id,
			error: { code, message: text },
		});
	};

	const relay = async (message) => {
		if (!secure) {
			return reply(
				message,
				`Refusing to send your password to ${url} without HTTPS. Use your store's https:// address in this extension's settings.`
			);
		}

		if ('initialize' === message.method) {
			session = null;
			protocol = null;
		}

		let result = await exchange(message);

		if (404 === result.status && session && handshake.initialize) {
			const error = await reopen();

			if (error) {
				return reply(message, error);
			}

			result = await exchange(message);
		}

		if (result.error) {
			return reply(message, result.error);
		}

		if ('initialize' === message.method) {
			startSession(result);
			handshake.initialize = message;
		}

		if ('notifications/initialized' === message.method) {
			handshake.initialized = message;
		}

		result.messages.forEach(send);
	};

	// One line of stdio is one JSON-RPC message. Messages run one at a time, in order: the
	// handshake must store its session before the next message goes out carrying it.
	let queue = Promise.resolve();

	const receive = (line) => {
		queue = queue
			.then(() => {
				let message;

				try {
					message = JSON.parse(line);
				} catch (error) {
					return reply({ id: null }, 'Parse error', -32700);
				}

				return relay(message);
			})
			.catch((error) => log(error.message));

		return queue;
	};

	const close = () =>
		queue.then(() =>
			session
				? fetch(url, {
						method: 'DELETE',
						headers: {
							Authorization: auth,
							[SESSION_HEADER]: session,
							...(protocol
								? { [PROTOCOL_HEADER]: protocol }
								: {}),
						},
				  }).catch(() => {})
				: undefined
		);

	return { receive, relay, close };
};

module.exports = { createRelay, isSecureEndpoint };
