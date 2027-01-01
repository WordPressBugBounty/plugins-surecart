# Module: customer-dashboard

The block customer dashboard: template parts + next-gen `customer-*` blocks, opt-in beside the
classic Stencil dashboard. Read `architecture.md` in this folder before changing it.

## Rules

- **Never edit the classic dashboard to serve the block one.** `packages/blocks/Blocks/Dashboard/*`,
  `packages/blocks/Controllers/*`, the Stencil dashboard components, `template-surecart-dashboard.php`
  and its CSS stay untouched. The only seam is `TemplateService::includeTemplate()` at `template_include`.
  Classic middleware is reused by calling it (`CustomerDashboardService::runMiddleware()`), never changed.
- **No block or shortcode name may collide with a classic one.** `BlockNamesTest` enforces it, and
  `TemplateService::BLOCKS` must list every new `customer-*` block (also tested).
- **A record named by the request is read through a Resource.** `find()` checks `read_sc_{cap}`
  (override `canRead()` for a different args shape), lists check `read_sc_{cap}s` *after* the classic
  `query_filter` runs. Never fetch a record by a URL id in a block controller without it. A flow block
  may query directly only when the query is scoped to `User::current()`'s own customer ids
  (`customer-payment-method-add`, `customer-subscription-payment`).
- **Action `label` stays a string** (the editor lists it); a label or `confirm` that depends on the
  item is a closure in `item_label` / `confirm`.
- **Writes go through the WP REST proxy** (`surecart/v1/...` via `@surecart/api-fetch`), so REST
  permissions decide ownership. After a write, re-render with `refresh()`; don't patch state in JS.
- **A view never prints a request, subscription id, return URL or key in `data-wp-context`.** Register
  it with `requestKey()` / `subscriptionKey()` and print the key as `data-sc:key` on the button or form
  that runs the action, and as `data-sc:fields` on the element holding its named controls. Keep the
  colon: `data-wp-bind` can't write such a name. `KeyedViewsTest` must render every view that does this.
- **What a request sends comes from its named controls or server state, never from context**, which is
  for looks only (busy, error, step). Name a control only if it should be sent. An input whose value is
  sent takes no `data-wp-bind--*`: re-rendering it resets what the customer typed.
- Block titles inside those elements use `wp_kses( $x, [ 'strong' => [], 'em' => [] ] )`.
- **Route params are validated in `Router`**: `model()` is a `ROUTES` key, `id()` matches
  `[A-Za-z0-9_-]{1,64}`, because both end up in API paths and query keys. Read them only via `Router`.
- **Links get an explicit base**: `url()` / `routeUrl()`, never a bare `add_query_arg()` (it reflects
  `REQUEST_URI`).
- **Field `render` callbacks return escaped HTML.** Field and action blocks echo them as-is.
- **Template part HTML carries no English.** Text comes from block PHP fallbacks (`! empty() ? : __()`).
- **A new screen** = a `Router::ROUTES` entry, a label in `Router::labels()`, and
  `templates/parts/customer-dashboard-{screen}.html` (`RouterTest` fails without the file).
  The AI Content Builder picks it up from `Router::screens()`; a new block must also be in
  `TemplateService::BLOCKS`, or the builder offers it on ordinary pages where it renders nothing.

## Gotchas

- **The design option is written on `admin_init`.** Until then `defaultDesign()` decides: no
  `surecart_migration_version` means a fresh install (blocks), anything else stays classic.
  Never give the registered setting a `default`: `add_option()` would then overwrite a stored `blocks`.
- **Children render before parents.** Blocks never pass loaded data down; they ask the memoized
  resource (`record()`, `items()`), and list templates push items through `ItemScope`.
- **All paginated lists on one screen share `?sc-page`.** Keep one paginated list per screen.
- **A part can be an AI Content Builder marker** (`surecart/ai-content-builder`, written by
  `SitePartService`), so never assume a part's content holds the dashboard blocks directly —
  render it, don't parse it.
- **`surecart/dashboard/block/before|after` get empty attribute/content args** in the block
  dashboard; the classic block's attributes don't exist here.
- **`usesBlocks()` is per request, `isOn()` is the store's choice.** An admin can preview the block
  dashboard (user meta `PREVIEW_META`) while customers stay classic, so anything that describes
  the store's setting (the settings toggle) reads `isOn()`. Saving the setting ends every preview.
- **Lists stack by their own width** (`@container sc-customer-list`), not the viewport, and set
  `width: 100%`: Chrome sizes a stretched flex child before its width, which inflated heights.
  Keep `width: 100%` on any block in a vertical dashboard stack that lays out with grid.
