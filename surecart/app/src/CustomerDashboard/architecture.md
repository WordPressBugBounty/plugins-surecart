---
module: customer-dashboard
---

# customer-dashboard

## Responsibility

- Owns the opt-in block customer dashboard: the design switch, routing the classic
  `?model=&action=&id=` URLs to template parts, the resource registry that reads customer data,
  and the canvas the dashboard page renders in when the block design is on.
- Does **not** own the classic dashboard. Both live side by side, the way instant checkout lives
  beside the classic buy page: the option `surecart_customer_dashboard_design` (`classic`|`blocks`)
  picks one per request at `template_include`, and switching back restores the classic page exactly,
  because nothing of it was changed or migrated. Fresh installs get `blocks`; existing installs are
  written `classic` on update (`UpdateMigrationServiceProvider::handleCustomerDashboardDesignMigration`).

## Shape and why

- **Template parts, not page content.** The dashboard page keeps its classic blocks for switching
  back; the block design renders the `customer-dashboard` part (shell: navigation + content slot)
  and `customer-dashboard-{screen}` parts, so each screen is edited and reset on its own in the Site
  Editor. Parts are hidden from the Site Editor, and the blocks from the inserter, while classic.
  Whether a request shows the sign-in screen (`surecart/customer_dashboard/show_sign_in`, true when
  signed out) is filterable, so the AI builder's preview can show it to the admin designing it.
- **Generic blocks over a resource registry.** Instead of a block per entity field, `customer-list`,
  `customer-list-template`, `customer-record`, `customer-field` and `customer-action` render any
  `Resource` (orders, plans, invoices, licenses…). A field or action is one PHP entry, filterable
  (`surecart/customer_dashboard/{resources,fields,actions}`), and the editor reads the same labels
  from `window.scCustomerDashboard`. Flows with real UI state (cancel, plan change, add payment
  method, login, account forms) are single blocks with their own script modules.
- **Server-rendered, JS for writes.** Screens are full page loads with server-side data (no client
  fetch skeletons). The `@surecart/customer-dashboard` store only paginates through the router region,
  confirms, runs REST requests and re-renders the region from the server afterwards.
- **Requests live in server state, keyed by an attribute on the real button.** kses keeps every
  `data-wp-*` attribute in Contributor posts, the Interactivity API hydrates every root on the page, and
  the HTML parser re-creates an unclosed formatting tag from the post *inside* our markup (SUR-6417).
  So a post can run any store action there, on load, and shadow any context value. It can't put
  a registered key on its own element: keys are random per render, and although a directive path can
  read one through a DOM node some store keeps in state, `data-wp-bind` can't write an attribute name
  with a colon. The same parser quirk can leave later post content inside a form, hence a marked
  element for the controls instead of the whole form. Forms ignore a submit no button made, because
  another block's action can be made to call `requestSubmit()`. An in-place router re-render merges the
  new state and updates the attributes together. Redirects from state are trusted for scheme only, so
  a `home_url()` on another origin still works.
- **Reuses the classic contracts**: URLs and redirect middleware, navigation (`DashboardController`
  and `surecart/dashboard/navigation`), list query filters, plan hooks, and the classic subscription
  middleware for nonce/permission/payment-intent gates.
