# AI Provider for Browser LLMs

A small WordPress plugin that lets the [WordPress AI Client](https://github.com/WordPress/php-ai-client) use the language model built into your browser, when WordPress runs in [WordPress Playground](https://wordpress.org/playground/). There's no API key, no server-side model, and nothing leaves your machine.

**[▶ Try it: WordPress Playground with the AI plugin and your browser's model](https://georgestephanis.github.io/ai-provider-for-browser-llms/)**

That link boots Playground with [this Blueprint](docs/blueprint.json):
- this plugin;
- the [AI plugin](https://wordpress.org/plugins/ai/), with its title, excerpt, summary and meta description features switched on.

It opens the block editor. Write a few paragraphs and use the AI plugin's suggestions. The page header shows whether your browser has a model. The **Test through PHP** button sends a prompt through `wp_ai_client_prompt()`.

## Which browsers

| Browser | Model | Status |
|---|---|---|
| Chrome (desktop) | Gemini Nano | Prompt API on web pages. The model downloads once (several GB), so use the **Download** button in the page header the first time. |
| Edge | Aion Instruct | Developer preview from Edge 158: turn on the Prompt API in `edge://flags`. |
| Safari, Firefox | none | WebKit and Mozilla oppose the Prompt API; neither offers a model to web pages. |

Nothing here is tied to a particular browser: the page checks whether `LanguageModel` exists and what `LanguageModel.availability()` returns. Any other browser that ships the Prompt API works without changes. Only the model's display name is browser-specific, and unrecognised browsers get a generic one.

If your browser has no model, WordPress still works. The provider simply reports itself as not configured.

## Setting up your browser

The plugin only needs the standard Prompt API. How you get a browser model differs by browser, so the steps for the ones we know of are below. The page header links here when your browser isn't ready.

### Chrome (desktop)

1. Use a recent Chrome. The Prompt API is available to web pages from Chrome 148.
2. Check the hardware requirements:
   - Windows 10 or 11, macOS 13 or later, Linux, or a Chromebook Plus.
   - At least 22 GB free on the drive holding your Chrome profile. Chrome deletes the model if free space drops below 10 GB.
   - Either a GPU with more than 4 GB of video memory, or 16 GB of RAM and at least 4 CPU cores.
3. Open the test page and click **Download the browser model** in the header. Chrome only starts the download from a click, and it takes a while (several GB, on an unmetered connection).
4. To check progress, or to see why the model is unavailable, open `chrome://on-device-internals`.

Chrome 160 and later remove the model if it hasn't been used for 45 days. The Download button brings it back.

### Microsoft Edge

1. Use Edge 158 or later (Edge 159 or later on Linux).
2. Open `edge://flags`, search for **Prompt API**, set it to **Enabled**, and restart Edge. This also turns on **Settings → Copilot and AI → On-device AI**, which is off by default in Canary, Dev and Beta.
3. Check the hardware requirements:
   - Windows 10 or 11, macOS 13.3 or later, or 64-bit Linux with Vulkan drivers.
   - At least 20 GB free on the drive holding your profile.
   - A GPU with 3 GB or more of video memory.
4. Open `edge://on-device-internals` to check status. **Device performance class** should be Medium or higher.

Edge's model can also be blocked by the enterprise policies `GenAILocalFoundationalModelSettings` or `ComponentUpdatesEnabled`.

### Other browsers

Safari and Firefox don't offer a model to web pages today. If they, or any other browser, ship the Prompt API, the test page will use it with no changes.

### Checking it from the console

In the page's developer console, `await LanguageModel.availability()` should return `"available"`. `"downloadable"` means the model isn't downloaded yet; `"unavailable"` means the browser or hardware can't run it.

## How it works

The browser exposes its model as `LanguageModel` (the [Prompt API](https://developer.chrome.com/docs/ai/prompt-api)). WordPress's AI Client runs in PHP. In Playground, PHP runs in your browser too, and php-wasm provides `post_message_to_js()`: PHP sends a string to JavaScript and waits for the reply.

1. The plugin registers a client-side provider, `browser-llm`. Before each request, it asks the page hosting Playground whether the model is available (`src/Bridge.php`). If it isn't, the provider isn't configured, and the AI Client and AI plugin treat it like any other unconfigured provider.
2. When the AI Client generates text, the plugin sends an OpenAI-style chat request to the host page.
3. The host page (`docs/host.js`) runs it on `LanguageModel` (`docs/engine.js`) and returns the completion.
   - JSON output uses the Prompt API's `responseConstraint`.
   - Temperature maps to the nearest `samplingMode`.
   - Max tokens and stop sequences are enforced by cutting off the streamed reply.

The model has to run in the host page, which is why the link goes to this repository's GitHub Pages site rather than straight to playground.wordpress.net:
- PHP runs in a Web Worker, where the Prompt API doesn't exist.
- On playground.wordpress.net, WordPress's own pages load from a separate origin (`wpsandbox.wordpress.net`) that isn't allowed to use the model. `LanguageModel.availability()` returns `"unavailable"` there.
- A Blueprint can't run code in the page around Playground.

On a normal WordPress server, `post_message_to_js()` doesn't exist and the provider never reports itself configured. For a provider that also works on regular servers (a worker tab relays jobs from PHP), see [AI Provider for WebLLM](https://github.com/ProgressPlanner/ai-provider-for-webllm).

## Options

The host page takes these URL parameters:

- `blueprint-url`: run a different Blueprint. It should install this plugin. For example, `https://georgestephanis.github.io/ai-provider-for-browser-llms/?blueprint-url=https://example.com/my-blueprint.json`.
- `plugin-zip`: install this plugin from another zip than the published one. The page fetches the zip itself, so it must be same-origin or allow CORS.

The published `plugin.zip` is built from `main` by `.github/workflows/pages.yml` and deployed with the `docs` folder. The Blueprint installs from that zip rather than from git, because Playground's CORS proxy only serves playground.wordpress.net.

To work on it locally, serve the `docs` folder and point `plugin-zip` at a zip of the plugin:

```bash
mkdir -p /tmp/stage/ai-provider-for-browser-llms
cp -R plugin.php src /tmp/stage/ai-provider-for-browser-llms/
(cd /tmp/stage && zip -qr "$OLDPWD/docs/plugin.zip" ai-provider-for-browser-llms)
python3 -m http.server 8000 --directory docs
# open http://localhost:8000/?plugin-zip=plugin.zip
```

## Requirements

WordPress 7.0 or later (the AI Client ships with it) and PHP 7.4 or later.

## License

GPL-2.0-or-later.
