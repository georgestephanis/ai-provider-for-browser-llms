/**
 * Boots WordPress Playground and lets its PHP use the browser's language model.
 *
 * The plugin calls `post_message_to_js()` from PHP (see src/Bridge.php). This
 * page answers those calls by running the browser model here, because:
 * - PHP runs in a Web Worker, where the Prompt API does not exist, and
 * - on playground.wordpress.net, WordPress's pages load from a separate origin
 *   that the Prompt API is not delegated to.
 *
 * URL parameters:
 * - `blueprint-url`: the Blueprint to run. Default `blueprint.json` next to this page.
 * - `plugin-zip`: install this plugin from another zip than the published one, e.g.
 *   for local testing. Fetched by this page, so same-origin or CORS-enabled.
 */
// eslint-disable-next-line import/no-unresolved
import { startPlaygroundWeb } from 'https://playground.wordpress.net/client/index.js';

const MESSAGE_TYPE = 'browser-llm';
const REPO = 'ai-provider-for-browser-llms';

const engine = window.browserLlmEngine;
const params = new URLSearchParams( window.location.search );

const statusEl = document.getElementById( 'status' );
const downloadButton = document.getElementById( 'download' );
const runButton = document.getElementById( 'run' );
const promptInput = document.getElementById( 'prompt' );
const output = document.getElementById( 'output' );

function setStatus( text ) {
	statusEl.textContent = text;
}

/**
 * Names the browser's model for the AI Client's model metadata.
 *
 * Only a label: the provider works with any browser that has the Prompt API.
 * Browsers we don't recognise get a generic name rather than a wrong guess.
 *
 * @return {string} A display name.
 */
function modelName() {
	const brands = (
		( navigator.userAgentData && navigator.userAgentData.brands ) ||
		[]
	).map( ( b ) => b.brand );
	if (
		brands.includes( 'Microsoft Edge' ) ||
		/\bEdg\//.test( navigator.userAgent )
	) {
		return 'Aion Instruct (Edge)';
	}
	if ( brands.includes( 'Google Chrome' ) ) {
		return 'Gemini Nano (Chrome)';
	}
	return 'Browser built-in model';
}

async function loadBlueprint() {
	const url = params.get( 'blueprint-url' ) || 'blueprint.json';
	// Revalidate: a stale cached Blueprint could point at an old plugin source.
	const response = await fetch( url, { cache: 'no-cache' } );
	if ( ! response.ok ) {
		throw new Error( `Could not load ${ url }: ${ response.status }` );
	}
	const blueprint = await response.json();

	// For local testing: install this plugin from a zip instead of GitHub.
	const zip = params.get( 'plugin-zip' );
	if ( zip ) {
		const zipResponse = await fetch( zip );
		if ( ! zipResponse.ok ) {
			throw new Error(
				`Could not fetch ${ zip }: ${ zipResponse.status }`
			);
		}
		const contents = new Uint8Array( await zipResponse.arrayBuffer() );
		for ( const step of blueprint.steps || [] ) {
			const data = step.pluginData;
			if (
				data &&
				typeof data.url === 'string' &&
				data.url.includes( REPO )
			) {
				step.pluginData = {
					resource: 'literal',
					name: `${ REPO }.zip`,
					contents,
				};
			}
		}
	}

	return blueprint;
}

/**
 * Answers one message from PHP.
 *
 * @param {string} data The JSON message from post_message_to_js().
 * @return {Promise<string|undefined>} The JSON reply, or undefined for messages that are not ours.
 */
async function onMessage( data ) {
	let message;
	try {
		message = JSON.parse( data );
	} catch {
		return undefined;
	}
	if ( ! message || message.type !== MESSAGE_TYPE ) {
		// Not ours: let other listeners answer.
		return undefined;
	}

	try {
		if ( message.action === 'ping' ) {
			return JSON.stringify( {
				ok: true,
				availability: await engine.availability(),
				name: modelName(),
			} );
		}
		if ( message.action === 'complete' ) {
			return JSON.stringify( {
				ok: true,
				result: await engine.complete( message.payload || {} ),
			} );
		}
		return JSON.stringify( { ok: false, error: 'Unknown action.' } );
	} catch ( error ) {
		return JSON.stringify( {
			ok: false,
			error: ( error && error.message ) || String( error ),
		} );
	}
}

/**
 * Browser-specific setup hints, shown when the model isn't ready.
 *
 * The plugin only relies on the standard Prompt API; these just tell people
 * where their browser hides the switches. Unknown browsers get no hint.
 *
 * @param {string} state The availability state.
 * @return {string} A hint, or ''.
 */
function setupHint( state ) {
	const name = modelName();
	if ( state === 'unavailable' && name.includes( 'Edge' ) ) {
		return 'In Edge, enable "Prompt API" in edge://flags and restart; edge://on-device-internals shows why the model is unavailable.';
	}
	if ( state === 'unavailable' && name.includes( 'Chrome' ) ) {
		return 'chrome://on-device-internals shows why the model is unavailable (often disk space or hardware).';
	}
	if ( state === 'downloading' && name.includes( 'Chrome' ) ) {
		return 'chrome://on-device-internals shows the download progress.';
	}
	return '';
}

async function showState() {
	const state = await engine.availability();
	const text = {
		available: `Ready: WordPress can use ${ modelName() } through the AI Client.`,
		downloadable:
			'Your browser supports a built-in model, but it has not been downloaded yet.',
		downloading: 'Your browser is downloading its built-in model…',
		unavailable: engine.isSupported()
			? "Your browser has the Prompt API, but its model can't run here right now."
			: 'This browser has no built-in model (Prompt API).',
	}[ state ];
	const hint = setupHint( state );
	setStatus( [ text || state, hint ].filter( Boolean ).join( ' ' ) );
	document.getElementById( 'help' ).hidden = state === 'available';
	downloadButton.hidden = state !== 'downloadable';
	if ( state === 'downloading' ) {
		setTimeout( showState, 5000 );
	}
}

downloadButton.addEventListener( 'click', () => {
	downloadButton.disabled = true;
	// Called straight from the click: the Prompt API needs a user gesture to download.
	engine
		.download( ( loaded ) =>
			setStatus(
				`Downloading the model… ${ Math.round( loaded * 100 ) }%`
			)
		)
		.catch( ( error ) =>
			setStatus( `Download failed: ${ error.message }` )
		)
		.finally( () => {
			downloadButton.disabled = false;
			showState();
		} );
} );

let client;
try {
	client = await startPlaygroundWeb( {
		iframe: document.getElementById( 'wp' ),
		remoteUrl: 'https://playground.wordpress.net/remote.html',
		blueprint: await loadBlueprint(),
	} );
} catch ( error ) {
	setStatus( `Playground failed to start: ${ error.message }` );
	throw error;
}

await client.onMessage( onMessage );
// Handy for debugging from the console.
window.playgroundClient = client;
runButton.disabled = false;
await showState();

// Sends a prompt through the AI Client in Playground's PHP, which calls back into this page.
runButton.addEventListener( 'click', async () => {
	runButton.disabled = true;
	output.textContent = 'Running wp_ai_client_prompt() in PHP…';
	const prompt = btoa(
		String.fromCharCode( ...new TextEncoder().encode( promptInput.value ) )
	);
	try {
		const response = await client.run( {
			code: `<?php
require '/wordpress/wp-load.php';
$result = wp_ai_client_prompt( base64_decode( '${ prompt }' ) )
	->using_provider( 'browser-llm' )
	->generate_text();
echo is_wp_error( $result ) ? 'Error: ' . $result->get_error_message() : $result;`,
		} );
		output.textContent = response.text || '(empty response)';
	} catch ( error ) {
		output.textContent = `Error: ${ error.message }`;
	} finally {
		runButton.disabled = false;
	}
} );
