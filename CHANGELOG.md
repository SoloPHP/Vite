# Changelog

## 1.0.1 — 2026-12-18

The public API and PHP 8.3 minimum are unchanged. Existing applications can upgrade without configuration changes.

### Fixed

- Long-running workers now pick up a new manifest when a deployment switches a symlink, including a link in a chain or a local `file://` URL.
- When the dev server removes the hot file during a read, Solo Vite falls back to the build.
- Asset URLs now encode literal `%` and `^` characters in file names. Existing escapes in the base URL stay intact.
- Reading assets preserves the application's last PHP error and respects `open_basedir` when resolving symlinks.

### Performance

- `version()` streams the manifest through xxh128, keeping the same hash without loading the whole file into memory.
- `tags()` traverses static imports without copying a list of dependencies at each level. Tag order and deduplication are unchanged.

### Documentation

- Added examples for a single CSS bundle with `build.cssCodeSplit: false` and for Content Security Policy during development.

### Internal

- Added PHP 8.6 to CI and PHPUnit 13.5 to the supported test tools. PHP 8.3 continues to use PHPUnit 12.5. Tests use Twig 3.31.1 or later in the 3.x series.

## 1.0.0 — 2026-11-09

### Added

- `Vite::tags()`: the tags that load one or more entries. While the dev server named in the hot file runs, the Vite client and the entries from it. Otherwise the build, as its manifest lists it: the CSS of each entry and of every chunk it imports, directly or not, the entry's script and a `modulepreload` link for each imported chunk, in the order of Vite's backend integration guide. Chunks that entries share are listed once.
- `Vite::devServer()`: the dev server's address from the hot file, or `null`, for what `tags()` does not print, such as React's Fast Refresh preamble.
- `Vite::version()`: a hash of the manifest, or of the dev server's address while it runs, for Inertia's asset version.
- `ViteException` for a hot file or build that cannot be read, with the reason; an entry not named by its path from the Vite root, in both modes; a manifest that is not valid; and an entry the build does not have or makes neither a script nor a stylesheet.
- `InvalidArgumentException` for a base URL with a query or a fragment.
- `Twig\ViteExtension`: the `vite()` function for Twig 3.

### Internal

- The tests read the manifest Vite 8.2 wrote for a sample app with shared chunks, an import of an import, a CSS entry and a dynamic import of a page that imports the app entry. CI runs them on PHP 8.3 to 8.5, with the lowest dependencies on 8.3, and without Twig.
