---
name: surecart-ai-content-builder
description: Design and build any page of a SureCart store — home, shop and collection pages, product page templates, a product's instant checkout (buy link) page, landing, About and Contact pages, checkout pages, the customer dashboard (its layout and every screen, once the customizable dashboard is on), and (on block themes) the header and footer — as HTML documents that render live product data. Use when someone asks for a custom SureCart shop page, product page, product template, storefront landing page, or wants an existing one changed or restyled, and whenever they show a screenshot or reference site and ask for a SureCart page that looks like it. Writes through the SureCart MCP abilities (get-content-vocabulary, preview-content, apply-content, list-content), so it needs the store connected and those abilities enabled. Not for restyling the checkout form's fields or the slide-out cart, and not for editing Gutenberg block markup.
---

# Build a SureCart page

You are writing an **AI Content Builder document**: plain HTML for layout, with `sc-*` element
tags where SureCart data belongs.

```html
<div class="card">
	<sc-product-title level="2"></sc-product-title>
	<sc-product-list-price></sc-product-list-price>
</div>
```

The plugin compiles it into one block tree and renders it through WordPress's block pipeline,
so every `sc-*` element is a real, already-shipped SureCart block. Product data, the
interactivity stores, script modules and every future fix arrive free. You never write block
markup, and you never write JavaScript.

**Layout is a canvas. Data is a schema.** Your CSS and HTML structure are unbounded — that is
the point of this format. The dynamic elements are a closed catalogue, and inventing one is the
single most common way to produce a page that looks fine to you and renders empty for the
merchant.

---

## Workflow

### Step 1 — Understand the brief before designing

**Ask, do not assume.** Guessing produces a page the merchant rejects, and rebuilding costs more
than a question. Use `AskUserQuestion` when any of these is unclear, batched into one round:

| Unknown                                                                      | Why it changes the build                                          |
| ---------------------------------------------------------------------------- | ----------------------------------------------------------------- |
| **Which page** — shop/collection, product template, or a landing page        | Decides the scope and the required wrapper element                |
| **Reference or free hand**                                                   | A screenshot or URL means matching it; free hand means you choose |
| **Brand colours and type**                                                   | Hardcoding a palette you invented is the most visible wrong guess |
| **What is on the card** — image, title, price, was-price, rating, quick view | Determines the element list                                       |
| **Filters, sort, search, pagination**                                        | Changes the whole layout, and see the one-list rule below         |

Do not ask what the vocabulary can answer. Ask about intent, not mechanics.

**If they gave you a screenshot or a URL**, read it carefully and say plainly which parts you can
reproduce and which you cannot, _before_ you build. That honesty is the deliverable — a merchant
told "we matched your design" when a control does not exist is worse off than one told the
control does not exist.

### Step 2 — Read the vocabulary. Never guess.

Call `surecart/get-content-vocabulary`, narrowing with `scope`:

| Scope                           | For                                                                              |
| ------------------------------- | -------------------------------------------------------------------------------- |
| `product-list`                  | shop pages, collection pages, product grids and rails                            |
| `product-page`                  | product page templates                                                           |
| `root`                          | elements needing no SureCart ancestor — cart icon, currency switcher, store logo |
| `cart`, `checkout`, `dashboard` | those surfaces                                                                   |
| `instant-checkout`              | a product's instant checkout (buy link) page                                     |
| `customer-dashboard`            | the customizable customer dashboard's layout and screens                         |

The response is generated from the blocks installed on _that_ site, so it is exact for its
version. It carries four things you must use:

-   `elements` — every legal tag, with its attributes, types, enums, defaults
-   `ancestors` / `parent` — where each element is legal
-   `rules` — the grammar the compiler enforces
-   `limits` — what to tell the user is impossible
-   `design` — the site's own palette, font families, font sizes, spacing and content width, each
    with the exact `var()` that reaches it, plus `tokens`: suggested values for the four identity
    properties, taken from what the theme styles

**Design from `design`, not from a blank page.** Start from the theme's colours, fonts and
spacing so the page looks like the rest of the site, and follow the brief where it asks for
something else. Only reference a preset `design` lists — a guessed slug such as
`--wp--preset--color--primary` on a theme without one resolves to nothing, with no error.

**Anything absent from `elements` does not exist.** An invented tag is dropped; an invented
attribute is ignored. Both are reported by preview, so there is no excuse for shipping one.

**Building a category section? Call `surecart/list-product-collections` first.** It returns each
collection's `slug` — what a list's `collection` attribute takes — plus its product `count`. Do
not invent collection names: an unknown one matches nothing, and a list that matches nothing
returns _the whole catalogue_ rather than failing, so a five-panel category section silently
shows the same products in every panel. The `count` also tells you which panels would render
empty, which the merchant would rather hear before you build than after.

### Step 3 — Write the document

Compose freely in HTML and CSS. Put `sc-*` elements where data goes. Follow the rules in
[`references/authoring.md`](references/authoring.md) — read it before your first document, and
re-read the CSS section before styling anything.

Start the stylesheet with the four design tokens on your root wrapper —
`--sc-doc-font-heading`, `--sc-doc-font-body`, `--sc-doc-accent`, `--sc-doc-radius` — set from
`design.tokens`, and reference them everywhere else. Size content with `design.layout` and space
it with `design.spacing` so sections line up with the theme's own. That is what makes "change the font"
a one-line patch later, and what the editor's design controls are built on.

### Step 4 — Preview, and show the user

Call `surecart/preview-content`. **Fix every problem before applying.** A problem is a real
defect, not a warning: a misplaced element does not fail loudly, it renders empty or reads the
wrong data. A `sc-product-title` outside a product loop silently shows the _page_ title.

**Then read the `html` it returns.** `problems: []` means the document parsed — not that the
page is right. Validation cannot see the three things that go wrong most often, and all three
are visible in the rendered HTML:

| Check in the rendered HTML                            | Why validation misses it                                                                                                      |
| ----------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------- |
| Did your grid class land on the element that repeats? | `sc-product-template` renders the `ul`; a class on `sc-product-list-content` styles a wrapper `div` and the grid does nothing |
| How many items actually came back?                    | An attribute the renderer ignores is still a legal attribute                                                                  |
| What heading level did card titles get?               | `sc-product-title` defaults to `level="1"` — one `h1` per card, at the theme's `h1` size                                      |

`preview-content` writes nothing, so call it as often as you like. It also removes any reason to
create a scratch page to "see if it works" — and if you did create one, delete it with
`surecart/delete-content` rather than leaving the merchant an orphan draft.

Then describe the structure to the user in plain language — sections, what repeats, what data
each part shows. Someone who can picture the page rejects a wrong structure in seconds; the same
person reading HTML approves it and finds out after it is live.

### Step 4b — If this is a product page, it is a template, not a page

A shop page is a page. **A product page is a template** — one copy renders for every product — so
it takes a different write path and a different document.

```
surecart/apply-content            → stores the document (destination: "product-template")
surecart/get-product-template     → what this store uses, and whether the product has its own
surecart/apply-product-template   → points the template at the document
```

Four things follow from it being a template:

-   **Pass `destination: "product-template"`** to `preview-content` and `apply-content`. It changes
    what counts as valid, so a document checked as a page will report wrongly as a template and
    vice versa.
-   **Do not write `sc-product-page`.** The template already wraps your document in it, which is
    what supplies the form and the product context. Declaring it again nests a form inside a form.
    Write the _contents_ of a product page.
-   **Ask whether this is for one product or all of them, and never assume.** `scope: "global"`
    changes every product page on the store at once; `scope: "product"` changes one. Someone
    showing you a design for a product almost always means that product. Global requires
    `confirm: true`.
-   **You do not choose template vs template part** — the active theme does. `get-product-template`
    reports which. A block theme edits a `wp_template`; a classic theme edits a `wp_template_part`.

Identify the product however is natural: its name, its SureCart id, or its WordPress post id all
resolve to the same thing.

The document is **referenced, not copied**. Re-running `apply-content` with the same
`document_id` updates every product page that points at it.

### Step 4c — A product's instant checkout page is a template too

The buy link page (`/buy/<product>`) checks out one product, and it is built from the same
template machinery as the product page — global or per product. Same three calls, with
`destination: "instant-checkout"` and `page: "instant-checkout"`:

```
surecart/apply-content            → stores the document (destination: "instant-checkout")
surecart/get-product-template     → page: "instant-checkout" — drawn_by, buy_link_enabled, override
surecart/apply-product-template   → page: "instant-checkout", scope product or global
```

-   **Do not write `sc-instant-checkout-form`.** The template wraps the document in it — that is the
    `<form>` and the checkout state. Write everything inside it: header, columns, product summary,
    fields, trust copy.
-   **Keep `sc-checkout-email`, `sc-checkout-payment` and `sc-checkout-submit`.** Without them no
    order can be placed, and preview reports it. Name, phone, address, shipping choices, coupon,
    order bumps, totals and terms are yours to place, order or drop.
-   **Show the product with an `sc-product-page` that has no product id.** The template supplies the
    product, and the checkout line item follows its price chooser and variant pills. Leave buy
    buttons out — they would add to a cart the shopper never sees.
-   **There is no theme header or footer.** Add `sc-buy-logo` and `sc-buy-customer-dropdown` if the
    page should have them.
-   **Every button you add is inside the checkout form** — give it `type="button"`.
-   **`drawn_by: "classic-checkout"` means stop.** The store renders its static checkout, so nothing
    designed here would show and no preview link can be made. Ask the merchant to turn on
    "Customizable Instant Checkout" (Settings → Design & Branding) first.
-   **`buy_link_enabled: false`** — shoppers get a 404 on that product's buy link until the
    merchant enables it on the product. You can still build and preview it.

The store's cart checkout is a different page: it stays `sc-checkout-form`, embedded whole.

### Step 5 — Apply

Call `surecart/apply-content` with a `document_id` you choose once and reuse forever for that
page. That id is what makes the write an upsert, so a rerun replaces the page instead of adding
a second copy.

**Leave `status` out.** A new page is saved as a draft and a replaced one keeps its status, so
publishing stays the merchant's decision. Give them the `edit_url` and the `url`.

To change an existing page: `surecart/list-content` to find it, read its document back, edit
_that_, and apply with the same `document_id`. Never rebuild from memory — the merchant may have
edited it in the editor since.

### The rest of the site

The same document format covers every page, not only the shop:

-   **An existing page** (About, Contact, the store's checkout or account page): pass its id or URL
    as `page_id` the first time you apply a `document_id`. That first call writes nothing: it
    returns a `preview_url` showing your design on that page. Send it to the merchant, and once
    they approve, call again with `confirm: true`. The page keeps its id and URL, its old content
    stays in its revisions, and a live page stays live. `list-content` returns
    `store_pages` — the checkout, dashboard, shop and cart pages SureCart points at — so take
    their ids from there.
-   **Checkout**: place `<sc-checkout-form></sc-checkout-form>` (the store's own form unless you pass
    `form`) and design the page around it — headline, order promise, trust and help copy, a
    two-column layout. The form itself renders in shadow DOM; you lay it out, you do not restyle
    it.
-   **Customer dashboard**: read `rules.customer_dashboard` first — it says whether this store
    can be designed.
    -   **Customizable dashboard off** (the classic one): do not design it. Ask the merchant to turn
        on "Customizable Customer Dashboard" in SureCart → Settings → Design & Branding, or to preview it
        from "Customize Dashboard" in the admin bar on the dashboard page, and wait. The only
        thing you can offer meanwhile is framing the classic page: `<sc-dashboard-area>` holding the
        `sc-customer-*` sections, adopted through `page_id` like any page — its sections render in
        shadow DOM you cannot style.
    -   **Customizable dashboard on**: every screen is a template part you design with
        `destination: "customer-dashboard"` and the `customer-dashboard` scope, then
        `apply-site-part` with `part: "dashboard"`. First the **layout** (no `screen`):
        navigation (`sc-customer-dashboard-navigation` with `sc-customer-dashboard-nav-link`
        items), logo, user menu and exactly one `sc-customer-dashboard-content`,
        where the screen renders. Let that slot fill the column beside the navigation (a
        `max-width` needs `margin-inline: auto`), and leave breadcrumbs out of the layout: the
        default screens carry their own. Then each **screen** you redesign (`screen: "home"`, `"orders"`,
        `"subscription"`, `"login"` …), built from `sc-customer-list` + `sc-customer-list-template`
        + `sc-customer-field` / `sc-customer-action`, `sc-customer-record`,
        `sc-customer-saved-items` and the form blocks —
        never containing `sc-customer-dashboard-content`. These render as plain HTML, so style
        them like any other element. Untouched screens keep their default, `login` renders
        without the layout, and the result's `live` says whether customers see it yet. Do not
        adopt the dashboard page — its content no longer renders.
-   **Collection pages** (`/collections/<slug>/`, any theme): one document renders every collection.
    Use `<sc-collection-title>` and `<sc-collection-description>` for the viewed collection's name
    and description, and an `sc-product-list` without `collection` — on a collection page the list
    shows that collection's products by itself. Store it with `apply-content`, then
    `apply-site-part` with `part: "collection"` (the same no-`confirm` first call as below).
-   **The cart** (slide-out drawer, any theme): there is no cart page; every add to cart opens this
    drawer. Build the whole document inside one `<sc-slide-out-cart>` — close button, a
    `sc-slide-out-cart-line-items` holding the `sc-cart-line-item-*` elements, subtotal, submit —
    and style it through your own classes. Store it with `apply-content`, then `apply-site-part`
    with `part: "cart"`; a document without the drawer is refused.
-   **Header and footer** (block themes only): store the document with `apply-content`, then call
    `apply-site-part` with `part: "header"` or `"footer"` and no `confirm`. That writes nothing and
    says what would be replaced; tell the merchant, wait for a yes, then call again with
    `confirm: true`. Use `sc-cart-menu-icon-button` for the cart. A classic theme returns
    `classic_theme` — say the theme owns its header and footer, and stop.

---

## Hard rules

These are not style preferences. Each one is a defect the compiler or a merchant will find.

1. **Every `sc-*` element gets an explicit end tag.** `<sc-product-title />` is not valid HTML;
   a browser parser nests every following sibling inside it.
2. **Never put `style` or `data-wp-*` on an `sc-*` element.** Wrap it and put them on the
   wrapper. A block's attributes are its contract; its internal markup is not yours to depend
   on.
3. **Never name an `sc-*` tag or an `sc-`/`wp-block-` class in a CSS selector.** Not as the
   subject, not as an ancestor, not as a child. Style your own wrappers and your own classes.
   Breaking this couples the page to markup SureCart is free to change, which is the exact
   problem this format exists to avoid.

    | Selector                                                                   | Verdict                                                                                            |
    | -------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------- |
    | `.shop__grid { display: grid }` — your class, put on `sc-product-template` | Correct                                                                                            |
    | `.shop__card:hover { box-shadow: … }`                                      | Correct                                                                                            |
    | `sc-product-list-content > ul { … }`                                       | Never — names SureCart's markup                                                                    |
    | `.shop__grid .wp-block-surecart-product-title { … }`                       | Never — same, one level down                                                                       |
    | `.shop__grid > li { margin: 0 }`                                           | Allowed — the generated `li` cannot take a class, so this is the only way to reset or position one |

    To reach any other `sc-*` element, give it a `class` — see rule 10.

4. **A `class` on an `sc-*` element is for painting, not positioning.** It does reach the
   rendered output — the sanctioned way to beat theme typography — but _where_ varies by
   block: on the heading for `sc-product-title`, on the `ul` for `sc-product-template`, and
   three levels in for `sc-product-quick-view-button`. Colour, size, weight and shadow are
   safe; absolute positioning is not, because the unclassed outer wrappers keep taking up
   space. To position an `sc-*` element, wrap it in your own element and position that.

5. **Never set `transform` on a product card or its ancestors.** Cards ship with a fade-up
   entrance animation that ends on a transform; yours replaces its final value and the card
   jumps into place. Animate `box-shadow`, `border-color`, `opacity` or `filter` instead.

6. **Set `level` explicitly on every `sc-product-title`.** It defaults to `1`, which puts an
   `h1` per card at the theme's `h1` size — 56px inside a 230px card on one real theme. Use
   `3` or `4` on a card.

7. **Never set `loading="lazy"` on an image above the fold.** A lazy hero delays the largest
   paint rather than speeding it up.
8. **Never use `prefers-color-scheme`.** On a WordPress page the _theme_ decides light or dark,
   not the operating system. Tint surfaces from `currentColor` with `color-mix` and let text
   inherit. This is the single most common mistake in this format and it produces black boxes
   on a white page.
9. **Never include a `<script>`.** For disclosure, tabs or dismissal use the
   `surecart/ai-content` interactivity namespace — see the authoring reference. Anything beyond it
   belongs in the theme.
10. **Put a list's controls inside that list.** `sc-product-list-search`, `-sort`, the filter
    elements and `sc-product-pagination` read which list they belong to from where they are
    rendered. Inside the right `sc-product-list` they work; outside one they control whichever
    list rendered last, or nothing.

    Several interactive lists on one page is **supported** — each gets its own URL keys from its
    position in the document (`products-page`, then `products-1-page`, …), so paginating one does
    not move the others. Do note that those keys come from document order, so reordering sections
    changes which list a shared filtered URL points at.

11. **Never fake a control.** No wishlist heart, no "free shipping" badge that isn't real data.
    A control that does nothing is worse than an absent one.
12. **Scope all CSS under `.sc-ai-content`.**
13. **Write the document formatted.** One element per line, indented by nesting. A document
    emitted as a single long line is unreadable in the editor and undiffable in review, and the
    merchant inherits it. `apply-content` re-indents on write as a safety net, but do not rely
    on it — the net is there for documents that arrive flat, not a licence to send them.

---

## What you cannot do

Read `limits` from the vocabulary for the live list. The standing ones:

-   **No wishlist or favourites** — SureCart has no such concept.
-   **No media upload.** Images come from products, or from URLs already in the Media Library.
-   **No sorting by name, popularity or best-selling.** Date, title, price or random only.
-   **No hand-picked ordering.** `include` chooses which products appear, never the order.
-   **No custom JavaScript.**
-   **A product with no featured image** renders SureCart's placeholder, which the document
    cannot restyle. Design the media slot so an empty one still reads as intentional — a light
    card rather than a hole.
-   **Inside the store checkout form (`sc-checkout-form`) and the classic dashboard's sections** —
    fields, buttons, tables. You design the page around them, not their internals. A product's
    instant checkout page and the customizable customer dashboard are the exceptions: their
    `sc-checkout-*` and `sc-customer-*` blocks are yours to lay out and style.
-   **Header and footer on a classic theme** — the theme owns them.

---

## Examples

Both are complete, working documents. Read one before writing your first page.

| File                                                                             | Shows                                                                                                                                       |
| -------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- |
| [`examples/shop-page.html`](examples/shop-page.html)                             | Filterable shop: toolbar, tag disclosure using the interactivity store, product grid, pagination, empty state                               |
| [`examples/product-detail-template.html`](examples/product-detail-template.html) | Product page template (`destination: "product-template"`): gallery, variant pills, price choices, buy buttons, sticky purchase bar, reviews |

---

## References

-   [`references/authoring.md`](references/authoring.md) — the format in detail: structure,
    CSS discipline, interactivity, and the traps that are not obvious
-   [`references/troubleshooting.md`](references/troubleshooting.md) — what a symptom means

## Not this skill

-   **Gutenberg block markup** → out of scope; edit it in the block editor
-   **Restyling the store checkout form's fields or the classic dashboard's tables** → out of scope;
    they are SureCart's own UI
-   **A new SureCart block** → out of scope; that is plugin development
