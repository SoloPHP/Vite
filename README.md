# Solo Vite

Solo Vite generates HTML tags for Vite assets in any PHP application. It loads entries from the dev server during development and from the build manifest in production. An optional Twig function renders the same tags.

[![Latest Version on Packagist](https://img.shields.io/packagist/v/solophp/vite.svg)](https://packagist.org/packages/solophp/vite)
[![PHP Version](https://img.shields.io/badge/PHP-8.3%2B-8892BF.svg)](https://php.net/)
[![License](https://img.shields.io/badge/license-MIT-green.svg)](LICENSE)

## Features

- **Dev server detection** — a Vite plugin writes the server address to `public/hot` for hot module replacement. When the file is missing or empty, Solo Vite uses the build. PHP never calls the dev server.
- **Every chunk an entry needs** — from the build, an entry comes with its CSS, the CSS of every chunk it imports, directly or not, and a `modulepreload` link for each of those chunks, as Vite's [backend integration guide](https://vite.dev/guide/backend-integration) describes.
- **Several entries, shared chunks once** — the entries of a page go to one call, such as the app and the page component of a first Inertia visit.
- **Your build layout** — the manifest and the URL the build is served at are settings, a CDN included.
- **Asset versioning** — `version()` hashes the manifest contents or the active dev server address for use with Inertia.
- **Actionable errors** — `tags()` raises `ViteException` for a missing build, an unknown entry or an invalid manifest. The message identifies the file or entry.
- **Safe markup** — Solo Vite encodes file names for URLs and escapes the resulting URLs for HTML.
- **No dependencies** — Twig is needed only for the Twig function.

## Installation

```sh
composer require solophp/vite
```

Requires PHP 8.3 or later in the 8.x series. For the optional Twig function, install Twig 3 with `composer require twig/twig:^3`.

## Set up Vite

This example uses Vite 8. It writes the manifest to `public/build/.vite/manifest.json`. Make sure the `public` directory exists before starting the dev server so the plugin can write `public/hot`.

```js
// vite.config.js
import { rmSync, writeFileSync } from 'node:fs'
import { defineConfig } from 'vite'

export default defineConfig(({ command }) => ({
    // The build is served from public/build, and the dev server serves the sources at its root
    base: command === 'build' ? '/build/' : '/',
    // public/ is the web root PHP serves: Vite has no static files of its own to copy there
    publicDir: false,
    plugins: [hotFile()],
    build: {
        outDir: 'public/build',
        emptyOutDir: true,
        manifest: true,
        // rollupOptions before Vite 8
        rolldownOptions: {
            input: ['resources/css/app.css', 'resources/js/app.js'],
        },
    },
    server: {
        port: 5173,
    },
}))

/**
 * Holds the dev server's address in public/hot while it runs, for Solo\Vite\Vite. Without
 * server.origin, the address is http://localhost and the port the server is given, `vite --port`
 * included, and it becomes the origin, so that URLs in the CSS point at the dev server too.
 */
function hotFile(file = 'public/hot') {
    let origin

    return {
        name: 'hot-file',
        apply: 'serve',
        // Runs once Vite has merged the command line into the config
        config(config) {
            origin = config.server?.origin ?? `http://localhost:${config.server?.port ?? 5173}`

            // A port another process holds must fail rather than move: the origin names this one
            return { server: { origin, strictPort: true } }
        },
        configureServer(server) {
            server.httpServer?.once('listening', () => {
                writeFileSync(file, origin)

                // Only a server that wrote the file removes it, so one that fails to start leaves
                // the running one's alone. Vite restarts the server with the config loaded anew:
                // one set of handlers per process is enough.
                const bound = Symbol.for('hot-file')
                if (process[bound]) {
                    return
                }
                process[bound] = true
                process.on('exit', () => rmSync(file, { force: true }))
                for (const signal of ['SIGINT', 'SIGTERM', 'SIGHUP']) {
                    process.on(signal, () => process.exit())
                }
            })
        },
    }
}
```

For a JavaScript entry without an HTML entry point, add `import 'vite/modulepreload-polyfill'` at the start of the entry unless you disabled the polyfill in Vite. See [Vite's backend integration guide](https://vite.dev/guide/backend-integration).

When PHP serves the page from a custom host, set `server.cors.origin` to the page's origin, such as `https://shop.test`. If the browser reaches Vite at a different address from the default `http://localhost:5173`, set `server.origin` to the browser-facing URL. The plugin writes that address to the hot file.

Keep the build and the hot file out of Git:

```gitignore
/public/build/
/public/hot
```

## Load the entries

```php
use Solo\Vite\Vite;

$vite = new Vite(
    manifestPath: __DIR__ . '/public/build/.vite/manifest.json',
    baseUrl: '/build/',
    hotFile: __DIR__ . '/public/hot',
);
```

Set `baseUrl` to the `base` Vite uses for the build. It can be a path such as `/build/`, a CDN URL such as `https://cdn.example.com/build/`, or `''` or `./` for URLs relative to the page.

Pass entry paths as written on disk, including spaces and literal percent signs. For example, `resources/js/100%.js` becomes `resources/js/100%25.js` in a dev server URL. Solo Vite preserves existing escapes in `baseUrl`.

Print the tags in the page's `<head>`, naming each entry as the build's `input` does, by its path from the Vite root:

```php
<?= $vite->tags('resources/css/app.css', 'resources/js/app.js') ?>
```

While the dev server runs, they load the Vite client, which brings hot module replacement, and the entries from the dev server:

```html
<script type="module" src="http://localhost:5173/@vite/client"></script>
<link rel="stylesheet" href="http://localhost:5173/resources/css/app.css">
<script type="module" src="http://localhost:5173/resources/js/app.js"></script>
```

Otherwise they load the build, as its manifest lists it. Here `app.js` imports two chunks, `shared` and `vendor`, and `shared` imports `vendor`:

```html
<link rel="stylesheet" href="/build/assets/app-Bb7ih_3w.css">
<link rel="stylesheet" href="/build/assets/app-6knr8Tro.css">
<link rel="stylesheet" href="/build/assets/vendor-Biq9W0SU.css">
<link rel="stylesheet" href="/build/assets/shared-YbeUx0a8.css">
<script type="module" src="/build/assets/app-B0eXWbkh.js"></script>
<link rel="modulepreload" href="/build/assets/vendor-BEl6AB2M.js">
<link rel="modulepreload" href="/build/assets/shared-LfwZkJ0t.js">
```

The tags are printed one after another, without line breaks.

### A single CSS bundle

With `build.cssCodeSplit: false`, import the CSS from JavaScript and use only JavaScript entries in the build configuration. Vite lists the combined stylesheet under `style.css` in the [manifest](https://vite.dev/guide/backend-integration), separately from the scripts. If the build emits that bundle, request it explicitly in build mode. The dev server handles the CSS import itself.

```php
<?= $vite->devServer() === null
    ? $vite->tags('style.css', 'resources/js/app.js')
    : $vite->tags('resources/js/app.js') ?>
```

Solo Vite leaves this choice to the caller because a dynamic import of a file named `style.css` can produce the same manifest entry.

### In production

A hot file of `null` loads the build even if a `public/hot` comes along with a deploy, and saves looking for it on every request:

```php
$vite = new Vite(
    manifestPath: __DIR__ . '/public/build/.vite/manifest.json',
    baseUrl: '/build/',
    hotFile: $debug ? __DIR__ . '/public/hot' : null,
);
```

## Twig

```php
use Solo\Vite\Twig\ViteExtension;

$twig->addExtension(new ViteExtension($vite));
```

```twig
{{ vite('resources/js/app.js') }}
{{ vite(['resources/css/app.css', 'resources/js/app.js']) }}
```

The function marks its output as safe HTML, so autoescaping leaves the tags as they are.

## Inertia

Pass `version()` as the asset version. In build mode, identical manifest contents produce the same version, even after a rebuild. In development, the version depends on the dev server address. Inertia uses a version change to trigger a full page reload on the next visit.

```php
use Solo\Inertia\Inertia;

$inertia = new Inertia($rootView, version: $vite->version());
```

The client loads the page component of a first visit once the app asks for it. To load it with the app instead, its CSS included, add it to the entries in the root template:

```php
<?= $vite->tags('resources/js/app.js', "resources/js/Pages/{$page['component']}.svelte") ?>
```

## React

`@vitejs/plugin-react` needs the preamble of Fast Refresh before the entries when the page does not come from the dev server. `devServer()` gives its address while it runs:

```php
<?php if (($devServer = $vite->devServer()) !== null) : ?>
<script type="module">
    import RefreshRuntime from <?= json_encode("$devServer/@react-refresh", JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>

    RefreshRuntime.injectIntoGlobalHook(window)
    window.$RefreshReg$ = () => {}
    window.$RefreshSig$ = () => (type) => type
    window.__vite_plugin_react_preamble_installed__ = true
</script>
<?php endif ?>
<?= $vite->tags('resources/js/app.jsx') ?>
```

## Content Security Policy

A page that sends a `Content-Security-Policy` has to let the dev server through while it runs: its origin in `script-src` and `style-src`, and in `img-src` and `font-src` for the files the CSS names, and its origin and its WebSocket, which carries hot module replacement, in `connect-src`. Leave `upgrade-insecure-requests` out then too: it would turn the dev server's `http://` URLs into `https://` ones. `devServer()` says when, and with a hot file of `null` in production the policy never changes there:

```php
$sources = "'self' https:";
$connect = "'self' https:";
$devServer = $vite->devServer();
if ($devServer !== null) {
    // The origin alone, without the path of a dev server that serves the sources under a base
    $origin = preg_replace('#^(\w+://[^/]+).*#', '$1', $devServer);
    $sources .= " $origin";
    $connect .= " $origin " . preg_replace('#^http#', 'ws', $origin);
}

header("Content-Security-Policy: script-src $sources; style-src $sources; img-src $sources; "
    . "font-src $sources; connect-src $connect");
```

## Which tags, in which order

From the dev server, the Vite client comes first. Then each entry loads as a stylesheet when it is a `.css`, `.less`, `.sass`, `.scss`, `.styl`, `.stylus`, `.pcss`, `.postcss` or `.sss` file, and as a module script otherwise.

From the build, the tags follow the order of Vite's backend integration guide. For each entry in turn:

1. Stylesheets: the entry's CSS, then the CSS of each chunk it imports, directly or not, each chunk after the chunks it imports itself. A CSS entry is a stylesheet itself.
2. A module script for each JavaScript entry, which the build makes a `.js` or `.mjs` file.
3. A `modulepreload` link for each chunk the entries import, so the browser fetches it along with the entry rather than after it.

The stylesheets of all the entries come first, then their scripts, then the preloads. A chunk that several entries import is listed once, and an entry that another one imports loads by its own script, not a preload. Dynamic imports are left out: they load when the code asks for them.

## Long-running workers

Each call reads the files it needs again. If deployments switch a symlink, pass the stable path through that link, such as `/srv/app/current/public/build/.vite/manifest.json`. Calling `realpath()` before constructing `Vite` would pin the worker to one release.

In build mode, `version()` streams the manifest into the hash. Pass all entries for a page to one `tags()` call so it reads the manifest once and lists shared chunks once.

## API

| Method | Behavior |
|---|---|
| `new Vite(string $manifestPath, string $baseUrl, ?string $hotFile = null)` | `$manifestPath` is the build's manifest. `$baseUrl` is the URL the build is served at, the `base` Vite builds with, with or without the trailing slash; `''` or `./` keep the URLs relative to the page. `$hotFile` holds the dev server's address while it runs; `null` always loads the build. A base URL with a query or a fragment throws `InvalidArgumentException`. |
| `tags(string ...$entries): string` | The tags that load the entries. No entries, no tags. |
| `devServer(): ?string` | The address from the hot file without surrounding whitespace or trailing slashes. Returns `null` if the file is disabled, missing or empty. |
| `version(): string` | A hash of the dev server's address while it runs, otherwise of the manifest. Empty when there is neither. |
| `new ViteExtension(Vite $vite)` | The Twig function `vite()`, which takes an entry or a list of entries. |

## Failures

File and manifest errors raise `Solo\Vite\Exception\ViteException`, a subclass of `RuntimeException`. Twig wraps it in `Twig\Error\RuntimeError` and exposes the original exception through `getPrevious()`.

- All three methods report read errors for files they access, including the underlying reason when available. `devServer()` only reads the hot file.
- `version()` returns `''` when both the dev server address and the manifest are absent. It hashes the manifest bytes without parsing JSON.
- `tags()` returns `''` for an empty argument list. In both modes it rejects empty entry names and paths starting with `/` or `./`. Use `resources/js/app.js` as the entry name.
- In build mode, `tags()` requires a manifest and a matching script or stylesheet for each requested entry. It validates the JSON object and the chunks it visits, including their `file`, `css` and `imports` fields.

In development, the browser requests entries directly from Vite. A mistyped file name can therefore produce a 404. If Vite exits unexpectedly and leaves a stale `public/hot`, remove it to switch back to the build.

## Development

```sh
composer install
composer check
```

`composer check` validates `composer.json`, checks PSR-12, runs PHPStan at the maximum level and runs the tests. The tests read the manifest Vite 8.2 wrote for a sample app with shared chunks, a CSS entry and a dynamic import.

## License

MIT. See [LICENSE](LICENSE) and the [changelog](CHANGELOG.md).
