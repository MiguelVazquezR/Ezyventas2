# Dev Server — Vite, HMR and Watcher Configuration

> Reference for keeping `pnpm dev` fast on this repository. Written after the cold-start freeze of 2026-12-03.

---

## 1. Running the environment

| Piece | Command / value |
|---|---|
| Frontend | `pnpm dev` (`vite`) — serves `https://ezyventas2.test:5173` |
| Backend | Herd serving `https://ezyventas2.test` |
| Build | `pnpm build` (`vite build`) |

The dev server runs **only with Herd/Valet**: `vite.config.js` hardcodes `server.host`, `server.hmr`
(`wss`), `detectTls: 'ezyventas2.test'` and `allowedHosts`. Without that block the HMR WebSocket is
rejected with `400` and the client retries forever.

`strictPort: true` is intentional: `public/hot` and the Herd certificate are bound to port 5173.
A second instance must fail loudly instead of moving to 5174, because two servers on different ports
share (and corrupt) `node_modules/.vite`.

---

## 2. `public/hot` decides what the browser loads

Laravel's `@vite` directive checks `public/hot`:

| State | Result |
|---|---|
| `public/hot` exists (written by `pnpm dev`) | Assets are served by the dev server, HMR active |
| `public/hot` missing | Laravel silently falls back to `public/build` (last production build) |

Consequences:

* If the UI ignores your edits **and** the console has no `[vite]` lines, check `public/hot` first.
  A page served from `public/build` looks perfectly fine, so the problem is easy to misdiagnose.
* Killing the dev server with `Stop-Process`/Task Manager skips Vite's exit handler and leaves a
  stale `public/hot`. Delete the file before starting the server again, otherwise the browser keeps
  requesting `:5173` with `net::ERR_CONNECTION_REFUSED`.

---

## 3. Watcher ignores (the freeze fix)

Chokidar watches every directory of the project unless told otherwise, and this repository has more
than 17 000 directories. Each one becomes an `fs.watch` handle, and on Windows registering new
handles becomes very slow once thousands are already open: the event loop stalled ~24 s while the
Sass dependencies of the first page were registered, so the first load froze for half a minute.

`server.watch.ignored` in `vite.config.js` now excludes `.git`, `.idea`, `.venv`, `.vscode`,
`node_modules`, `vendor`, `storage`, `bootstrap/cache`, `public/build`, `public/hot` and `tools`
(`tools/ml` alone holds ~6 400 directories: a Python virtualenv plus the model pipeline, and it is
not imported by the frontend).

Measured effect of the ignore list:

| Metric | Before | After |
|---|---|---|
| `layout.scss` compile (cold) | 24.4 s | 2.06 s |
| `styles.scss` compile (cold / warm) | — | 2.25 s / 0 ms |
| Dev server ready | — | ~700 ms |
| First page load (empty dep cache) | hang | ~3.9 s |
| Reload with warm cache | — | ~0.5 s |

> **Rule:** every new large, non-frontend directory added to the repository (datasets, virtualenvs,
> binaries, exports) must be appended to `server.watch.ignored`. Otherwise the freeze comes back.

Sass itself was never the bottleneck: compiled with plain `sass` it takes ~123 ms.

---

## 4. Dependency pre-bundling

`optimizeDeps.include` lists every package the app imports (69 entries as of today) so esbuild
bundles them during dev server startup instead of on first navigation. On-demand discovery costs
several seconds and forces a full page reload every time a new package appears.

> **Rule:** when a page starts importing a package that is not in the list, add it to the matching
> group, then delete `node_modules/.vite` so the optimized bundle is rebuilt.

`sass-embedded` (not `sass`) is the Sass implementation the project depends on; the dev script is a
plain `vite`, so the deprecated `vite optimize` pre-pass is intentionally gone.

---

## 5. Verifying HMR

1. `pnpm dev` and open `https://ezyventas2.test/login`.
2. The DevTools console must print `[vite] connecting...` and `[vite] connected.`
3. Edit a component's `<script setup>`: the server logs
   `[vite] (client) hmr update /resources/js/Pages/Auth/Login.vue, /resources/css/app.css` and the
   page updates without reloading (component state survives).
4. Editing only a `<style>` block reports the CSS file alone — that is expected.

HMR diagnostic data gathered during the fix: WebSocket `wss://ezyventas2.test:5173/?token=…`
answered `101 Switching Protocols`; the only failed request in the network log was a
`net::ERR_ABORTED` without URL (a cancelled speculative request, harmless, also present when the
same page is served from `public/build`).

---

## 6. Troubleshooting checklist

| Symptom | Cause | Fix |
|---|---|---|
| Page loads but edits are ignored | `public/hot` missing → serving `public/build` | Delete `public/hot`, run `pnpm dev` |
| `ERR_CONNECTION_REFUSED :5173` | Stale `public/hot` from a killed server | Delete `public/hot`, restart `pnpm dev` |
| HMR retries forever, `400` on upgrade | `allowedHosts`/`hmr.host` capitalization | Keep the lowercase host `ezyventas2.test` |
| First load hangs ~30 s | A large directory is not ignored by the watcher | Add it to `server.watch.ignored` |
| One extra full reload on first visit | Package missing from `optimizeDeps.include` | Add it, clear `node_modules/.vite` |
