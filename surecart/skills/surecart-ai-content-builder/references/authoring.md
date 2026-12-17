# Authoring a document

Everything here was learned by building pages and watching them break. Read the CSS section
before you style anything.

## Anatomy

```html
<!-- optional: names the page if a tool reads it -->
<style>
/* scoped under .sc-ai-content, wrappers only */
</style>

<div class="my-page">
    ... HTML, with sc-* elements where data belongs ...
</div>
```

A document is a fragment, not a full page. No `<html>`, `<head>` or `<body>`. The theme supplies
the header, footer and page chrome; you own the content area.

## Structure: wrappers and loops

Two things drive the shape of every document.

**An element's `ancestors` say where it is legal.** `sc-product-title` needs
`sc-product-template`, `sc-product-page`, `sc-product-quick-view` or `sc-sticky-purchase` above
it *somewhere* — not necessarily as the direct parent. Outside all of them it renders the page
title instead of a product's, which is worse than empty because it looks like it worked.

**An element with `repeats: true` is a loop.** `sc-product-template` renders its contents once
per product. Everything inside it — including your plain HTML — repeats.

```html
<sc-product-list per-page="12">
    <sc-product-template class="grid">
        <article class="card">           <!-- repeats per product -->
            <sc-product-title level="2"></sc-product-title>
        </article>
    </sc-product-template>
</sc-product-list>
```

### The loop emits its own markup

This catches everyone once. `sc-product-template` renders a `<ul>` and one `<li>` per product,
and **your `class` lands on that `<ul>`** — it is not a wrapper around it:

```css
/* WRONG — matches nothing */
.sc-ai-content .grid > ul { display: grid; }

/* RIGHT — .grid *is* the ul */
.sc-ai-content .grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(230px, 1fr));
    gap: 32px;
    list-style: none;
    margin: 0;
    padding: 0;
}
.sc-ai-content .grid > li { margin: 0; }
```

The template also wraps each item in a `<form>` and an `<a>`, so **do not put links inside a
card** — no `is-link="true"` on a title or image inside `sc-product-template`. The whole card is
already a link, and nested anchors are invalid HTML that browsers tear apart.

Here is the whole tree, so nothing about it is a surprise. Given this document:

```html
<sc-product-list per-page="12">
    <sc-product-template class="grid">
        <article class="card">
            <sc-product-title level="3"></sc-product-title>
        </article>
    </sc-product-template>
</sc-product-list>
```

you get this DOM — the indented lines are SureCart's, the marked ones are yours:

```
div.wp-block-surecart-product-list          <- the list, holds the router region
  ul.grid                                   <- YOUR class, from sc-product-template
    li.sc-product-item                       <- one per product, has the fade-up animation
      form                                   <- add-to-cart form
        a.sc-product-item-link               <- wraps the whole card
          article.card                       <- YOUR markup starts here
            h3.wp-block-surecart-product-title
  div.sc-block-ui                            <- loading overlay, sibling of the ul
```

Two consequences worth internalising:

- Your grid class is on the `ul`, and the thing it lays out is `li.sc-product-item`. There are
  four elements between that `li` and your `article`, all of them SureCart's. Give the `li`'s
  child nothing to fight: put the card's padding, border and background on your `article`, and
  give the `li` only `margin: 0`.
- The `li` carries the entrance animation, which ends on a `transform`. Setting `transform` on
  the `li` or your `article` — a hover lift, say — replaces that final value and the card jumps.
  Use `box-shadow` and `border-color` for hover instead.

`sc-product-list-content` is **optional**. It renders one more `div` between the list and your
`ul`, and exists to give the list's own layout controls something to act on. Omit it unless you
need it — and if you do include it, remember your grid class still belongs on
`sc-product-template`, because that is the element that becomes the `ul`.

### Product lists take flat query attributes

`per-page`, `offset`, `order`, `order-by`, `search` and `include` are expanded into the block's
nested query for you:

```html
<sc-product-list per-page="8" offset="5" order-by="date" order="desc">
```

Use `offset` to give curated rows different products on one page.

To hand-pick products, `type="custom"` and `include` go together — one without the other
silently returns the whole catalogue:

```html
<sc-product-list type="custom" include="prod_id_one,prod_id_two,prod_id_three">
```

`include` selects *which* products, never their **order**. The list always sorts by `order-by`,
so a curated row comes back newest-first regardless of how you ordered the ids. If the merchant
needs an exact sequence, say so rather than shipping a row that looks arbitrary to them.

**`limit`, `ids` and `collection-id` are traps.** All three are pre-v3 attributes that
`block.json` still declares, so they look real. Nothing reads them at render time: a list with
`limit="3"` shows 15 products and reports no error. Use `per-page`, `include` and `collection`.
`preview-content` names all three if you slip.

### Several lists on one page

This is supported, and it is how any real storefront homepage is built — a deals rail, a
category strip, a main grid. Each list gets its own URL keys from its position in the document:

| list | its URL keys |
|---|---|
| first `sc-product-list` in the document | `products-page`, `products-order`, `products-search`, … |
| second | `products-1-page`, `products-1-order`, … |
| third | `products-2-page`, … |

So paginating or filtering one list does not move the others. Two consequences:

- **A list's controls must be inside that list.** `sc-product-list-search`, `-sort`, the filter
  elements and `sc-product-pagination` learn which list they belong to from where they render.
  Outside a list, a control drives whichever list rendered last — or nothing.
- **Document order is the identity.** Move a section above another and its keys change, so a
  filtered URL someone bookmarked or shared now points at a different list. Worth mentioning to
  the merchant if you reorder a page that is already live.

## Product pages: the document goes inside the form

A product page document is placed inside the template's `surecart/product-page` block, which
renders a `<form>` and supplies the context every `sc-product-*` element reads. So the document
is the *contents* of a product page, never a whole one:

```html
<div class="pdp">
    <div class="pdp__media">
        <sc-product-media></sc-product-media>
    </div>
    <div class="pdp__body">
        <sc-product-sale-badge></sc-product-sale-badge>
        <sc-product-title level="1" class="pdp__title"></sc-product-title>
        <div class="pdp__price">
            <sc-product-selected-price-amount></sc-product-selected-price-amount>
            <sc-product-selected-price-scratch-amount></sc-product-selected-price-scratch-amount>
        </div>
        <sc-product-variant-pills><sc-product-variant-pill></sc-product-variant-pill></sc-product-variant-pills>
        <sc-product-quantity></sc-product-quantity>
        <sc-product-buy-buttons><sc-product-buy-button></sc-product-buy-button></sc-product-buy-buttons>
        <div class="pdp__desc"><sc-product-description></sc-product-description></div>
    </div>
</div>
```

Note what is **absent**: no `sc-product-page`. Pass `destination: "product-template"` so
validation judges the document against the tree it will actually render in — the elements above
all require a `sc-product-page` ancestor, and it is the template that provides it.

Three elements must not be left childless, because each renders a container and a label and then
lays out children that are not there:

- `sc-product-buy-buttons` needs `sc-product-buy-button` — miss it and the add-to-cart control
  is an empty box.
- `sc-product-price-chooser` needs `sc-product-price-choice-template` (which in turn holds
  `sc-price-name`, `sc-price-amount`, `sc-price-interval`, …) — miss it and you get a
  "Choose a plan" heading above nothing.
- `sc-product-variant-pills` needs `sc-product-variant-pill`.

**`sc-product-review-form` is a dialog, not an inline form.** It renders a closed overlay that
takes up no space, and `sc-product-review-add-button` is what opens it. Put it in the document,
but do not give it a heading or a panel — a heading sitting above a closed dialog looks exactly
like a section that failed to load.

**`sc-product-review-add-button` needs `button-type="text"` or `"both"`** to show its label.
Any other value satisfies neither the icon test nor the label test and the button renders as an
empty pill.

**Always give `sc-product-template` a class**, in a related-products list as much as a shop grid.
It becomes the list element the cards sit in, so with no class there is nothing to hang a grid on
and every card stacks at its natural width — a single product image can be over 1000px tall.

`sc-product-selected-price-*` reads the *currently selected* price, so it updates live as the
shopper changes a variant. `sc-product-list-price` does not — that one is for cards in a list.

## Instant checkout: the document goes inside the checkout form

A product's instant checkout (buy link) page works the same way one level up. Its template wraps
the document in `sc-instant-checkout-form`, which renders the `<form>`, seeds the checkout from
the product, and owns the loading overlay and the success dialog. Pass
`destination: "instant-checkout"` and write the whole page *inside* it:

```html
<div class="buy">
    <header class="buy__head">
        <sc-buy-logo></sc-buy-logo>
        <sc-buy-customer-dropdown></sc-buy-customer-dropdown>
    </header>
    <section class="buy__product">
        <sc-product-page>
            <sc-product-media></sc-product-media>
            <sc-product-title level="1" class="buy__title"></sc-product-title>
            <sc-product-selected-price-amount></sc-product-selected-price-amount>
            <sc-product-price-chooser>
                <sc-product-price-choice-template>
                    <sc-price-name></sc-price-name>
                    <sc-price-amount></sc-price-amount>
                </sc-product-price-choice-template>
            </sc-product-price-chooser>
        </sc-product-page>
    </section>
    <section class="buy__form">
        <sc-checkout-form-errors></sc-checkout-form-errors>
        <sc-checkout-email></sc-checkout-email>
        <sc-checkout-name></sc-checkout-name>
        <sc-checkout-payment><sc-checkout-payment-label></sc-checkout-payment-label></sc-checkout-payment>
        <sc-checkout-coupon></sc-checkout-coupon>
        <sc-checkout-totals>
            <sc-checkout-subtotal>
                <div class="buy__row">
                    <sc-checkout-subtotal-label></sc-checkout-subtotal-label>
                    <sc-checkout-subtotal-amount></sc-checkout-subtotal-amount>
                </div>
            </sc-checkout-subtotal>
            <sc-checkout-total>
                <div class="buy__row buy__row--total">
                    <sc-checkout-total-label></sc-checkout-total-label>
                    <sc-checkout-total-amount></sc-checkout-total-amount>
                </div>
            </sc-checkout-total>
        </sc-checkout-totals>
        <sc-checkout-submit show-total="true" full="true"></sc-checkout-submit>
    </section>
</div>
```

- **No `sc-instant-checkout-form`** — the template supplies it, exactly as a product template
  supplies `sc-product-page`.
- **`sc-checkout-email`, `sc-checkout-payment` and `sc-checkout-submit` are required.** They are
  the three blocks the shipped template locks; without one, no order can be placed.
- **`sc-product-page` takes no product id here.** It renders the buy page's product, and the
  checkout line item follows its price chooser and variant pills. It is unwrapped into a `div`
  on render, so it nests no form. Leave buy buttons and quantity out of it — the checkout owns
  quantity through `sc-checkout-line-items`.
- **Summary rows are yours to lay out.** `sc-checkout-subtotal`, `sc-checkout-tax` and
  `sc-checkout-total` render a bare row around whatever is inside them, so a label and an amount
  placed directly in one stack like plain text. Wrap each pair in your own row —
  `.buy__row { display: flex; justify-content: space-between; align-items: baseline }` — the
  same wrapper the shipped template uses.
- **The page is standalone** — no theme header or footer. `sc-buy-logo` and
  `sc-buy-customer-dropdown` are the store's own logo and the signed-in shopper's menu.
- **Buttons you add are inside the checkout form**, so `type="button"` on every one.

### What the merchant can change without you

Worth knowing when you decide how much to bake into CSS versus leave as an attribute. With
**Edit on page** (from the block or the admin bar), a merchant clicks any text or element on the
live page and edits it there:

- **Copy** — any text inside a heading, paragraph, link, button, list item, label or span.
- **An element's own attributes** — everything the element declares, so `per-page` on a list or
  `show-thumbnails` on the media, with the same enums and defaults you get from
  `get-content-element`.
- **Which heading a line of copy uses** — h1–h6 and p are interchangeable in place. Only those:
  a merchant cannot turn a `button` or a link into a paragraph, because a button often carries the
  click handler behind a tab or an accordion row.
- **Bold, italic and links inside copy** — `<strong>`, `<em>`, `<a>` and `<br>`, and nothing else.
  A line is edited as its element's whole contents, so a merchant can format a word inside it.

That last one has a consequence for you: **a line holding a store element cannot be formatted.**
`<p>From <sc-price-amount></sc-price-amount> a month</p>` offers plain wording only, because
writing it back through the inline filter would delete the element. When a sentence mixes copy and
live data, put the copy in its own element if you want it formattable:
`<p><span>From</span> <sc-price-amount></sc-price-amount> <span>a month</span></p>`.

That last one is worth designing for: **style headings by class, not by tag.** A rule written for
`h2` stops applying the moment a merchant changes the level, and the section looks broken. Give
the heading a class of your own and style that, and the level becomes theirs to choose.

What they cannot change there is anything that lives in the document's `<style>` block: font
sizes, colours, spacing and layout. So a value the merchant is likely to want to tune is better
expressed as an element attribute or as copy than hard-coded into a CSS rule — and the page's
fonts, accent and radius belong in the design tokens (see the CSS section), which is where the
editor's design controls will reach them.

### Change a document with `patch-content`, not `apply-content`

`apply-content` rewrites the whole document. Use it once, to create the page. Every change after
that goes through `patch-content`, which replaces exact strings:

```
patch-content(document_id: "my-pdp", edits: [
    { old_str: "icon-name=\"sun\"",  new_str: "icon-name=\"leaf\"" },
    { old_str: "Free shipping",      new_str: "Free delivery" },
])
```

A real product page reaches tens of kilobytes, and resending it to change one icon is both the
slowest part of the loop and the riskiest — every unrelated line gets rewritten, so a regression
cannot be traced to the change that caused it.

Three rules:

- **Copy `old_str` out of `list-content`**, not out of your own draft. A document is reformatted
  when stored, so the indentation on disk is rarely the indentation you sent. This is the most
  common reason an edit is rejected.
- **Each `old_str` must appear exactly once.** For a repeated string — a class, a closing tag —
  extend it with surrounding lines until it is unique rather than sending the shortest match.
- **It is all or nothing.** One rejected edit leaves the page untouched, so a failed call is
  always safe to correct and retry.

Send several edits in one call when making several changes: one validation pass, and the page is
never half-updated in between.

### Nothing starts open by itself

Seeding `data-wp-context='{"selected":"first"}'` does **not** open anything on first paint.
`state.isSelected` is resolved in the browser, and the element it measures is not attached on the
first hydration pass — so nothing is marked open until the shopper clicks.

Every collapsible group needs the CSS fallback, **accordions and FAQ lists included**, not just
tabs:

```css
.sc-ai-content .group:not(:has(.panel.is-on)) .panel.is-default { display: block; }
.sc-ai-content .group:not(:has(.btn.is-on)) .btn.is-default .chev { transform: rotate(180deg); }
```

Give the group a class of your own to hang `:not(:has())` on — a bare wrapper carrying only
`data-wp-interactive` has nothing to select. A group meant to start fully closed needs no
fallback: seed it with a value no item carries, such as `"none"`.

### Theme styles win on bare tags

A bare HTML tag inherits the active theme, and the theme usually wins because the document never
said otherwise. This does not error and does not show up when previewing against a different
theme — it just looks like the design was never applied. The measured offenders:

| Tag | What the theme adds |
|---|---|
| `table`, `th`, `td` | a full 1px grid and outer border |
| `button` | background, box-shadow, border-radius |
| `select` | a fixed height that clips descenders |
| `h1`–`h6` | its own colour and font family |
| `a` | its own link colour |

Reset what you use, scoped under `.sc-ai-content`:

```css
.sc-ai-content .my-table, .sc-ai-content .my-table th, .sc-ai-content .my-table td { border: 0; }
```

### Anchors and classes

`id` on an `sc-*` element now reaches the rendered HTML, so in-page links work:
`<sc-product-description id="details">` is linkable as `#details`.

**An element name is not a class name.** `<sc-product-media>` renders with the class
`wp-block-surecart-product-media`, so a rule written for `.sc-product-media` matches nothing, is
dropped, and leaves the page looking unstyled with no error. Validation reports this now, but the
habit to build is: put your own class on the element, or wrap it and style the wrapper. Real inner
classes such as `.sc-choice` and `.sc-choices` do exist and may be named when nothing of yours can
reach the same element.

### The variant selector has two shapes

`sc-product-variant-pills` renders **pills or a native `<select>`**, and the document does not
decide which — the merchant does, per option, in the product's variant settings. An option set to
dropdown comes out as `<select class="sc-form-select">` from the same element that gives pills
elsewhere, and there is no attribute to override it.

So: style both shapes, and **never build a custom dropdown around this element.** Wrapping it in
your own `data-wp-interactive` rebinds the namespace for the subtree and breaks the picker — and
the platform already ships the dropdown you were about to rebuild.

The swatch markup below applies to the pill shape. Under an option set to dropdown, a composed
pill's children are not rendered at all.

### Image swatches

A variant pill is a container. Fill it and each option becomes a swatch; leave it empty and it
renders the option value as text, which is what you want for sizes.

```html
<sc-product-variant-pills class="swatches">
    <sc-product-variant-pill>
        <sc-product-variant-pill-image size="medium" aspect-ratio="1"></sc-product-variant-pill-image>
        <sc-product-variant-pill-label></sc-product-variant-pill-label>
    </sc-product-variant-pill>
</sc-product-variant-pills>
```

You author **one** pill and it repeats per option value, the same way a product template repeats
per product. The image is whichever gallery image the merchant tagged with that option value —
the same tag that already swaps the main product image when a shopper picks one, so no new
merchant step is involved and nothing needs to be passed in.

Two consequences worth designing around:

- **An untagged option renders no image.** The pill then falls back to its option value as text,
  so the control still works — but a swatch row where only some options have photos looks broken.
  Include `sc-product-variant-pill-label` and the row reads as intentional either way.
- **There is no colour chip.** An option has nowhere to store a hex value, so a palette of plain
  colour squares cannot be built. Tag a photo of each colourway instead.

Never put a link or a button inside a pill. The pill *is* the control — it carries
`role="radio"` and its own click handler, and a nested control swallows the selection.

### Per-price rows: subscribe and save

A chooser can hold several `sc-product-price-choice-template`s, each naming the prices it applies
to. That is how a subscription row carries savings copy and a benefit list while the one-off row
stays a bare price:

```html
<sc-product-price-chooser label="Frequency">
    <sc-product-price-choice-template for="recurring" class="plan plan--sub">
        <div class="plan__head">
            <strong>Subscribe &amp; save</strong>
            <sc-price-scratch-amount></sc-price-scratch-amount>
            <sc-price-amount></sc-price-amount>
        </div>
        <ul class="plan__perks">
            <li>10% off every order</li>
            <li>Skip or cancel anytime</li>
        </ul>
    </sc-product-price-choice-template>

    <sc-product-price-choice-template for="one-time" class="plan">
        <strong>One-time purchase</strong>
        <sc-price-amount></sc-price-amount>
    </sc-product-price-choice-template>
</sc-product-price-chooser>
```

`for` takes `recurring`, `one-time`, or a price id. Omit it and the row renders for every price,
which is what a single-row chooser has always done.

**The failure mode is silence.** A price that no row names renders *nothing* — no error, just a
chooser that comes out short. So either scope in pairs, as above, or leave one row without a
`for` to take whatever is left. A misspelt keyword (`for="subscription"`) is reported as a
problem for the same reason: rendering would not report it.

### Replacing the quantity glyphs

The stepper buttons take content too, and follow the same empty-keeps-the-default rule:

```html
<sc-product-quantity>
    <sc-product-quantity-control class="qty">
        <sc-product-quantity-input-decrease><span aria-hidden="true">&minus;</span></sc-product-quantity-input-decrease>
        <sc-product-quantity-input></sc-product-quantity-input>
        <sc-product-quantity-input-increase><span aria-hidden="true">+</span></sc-product-quantity-input-increase>
    </sc-product-quantity-control>
</sc-product-quantity>
```

Leave them empty for the stock plus and minus icons. The buttons carry their own `aria-label`, so
mark decorative glyphs `aria-hidden`.

### A sticky purchase bar

`sc-sticky-purchase` can be composed and laid out like any other container. It reveals itself once
the page's buy button scrolls out of view — there is no attribute to set:

```html
<sc-sticky-purchase class="bar">
    <sc-product-title></sc-product-title>
    <sc-product-selected-price-amount></sc-product-selected-price-amount>
    <sc-product-buy-buttons><sc-product-buy-button add-to-cart="true" text="Add"></sc-product-buy-button></sc-product-buy-buttons>
</sc-sticky-purchase>
```

**Leave `show-sticky-purchase-button` off the buy button.** That attribute renders SureCart's own
bar in addition to yours, and you end up with two fixed bars at the same offset. It exists for
pages that have no bar of their own. Put a buy button inside your bar, or it has nothing to act on.

## CSS

**Scope everything under `.sc-ai-content`, and never name an `sc-*` tag or an `sc-`/`wp-block-`
class in a selector.** The rule is about *names*, not depth — a child combinator does not make
SureCart's markup yours:

| Selector | Verdict |
|---|---|
| `.sc-ai-content .grid { display: grid }` — your class on `sc-product-template` | Correct |
| `.sc-ai-content .card:hover { box-shadow: … }` | Correct |
| `.sc-ai-content .card__media > figure { margin: 0 }` | OK — `figure` is generic, and the parent is yours |
| `.sc-ai-content sc-product-list-content > ul { … }` | Never — names a SureCart tag |
| `.sc-ai-content .grid .wp-block-surecart-product-title { … }` | Never — names SureCart's class |
| `.sc-ai-content .grid > li { margin: 0 }` | Allowed — see below |

The `li` the loop generates is the one exception, because there is no way to put a class on it:
`.your-grid > li` is how you reset its margin or position an individual card
(`> li:nth-child(2)`). Keep those rules to layout, and keep `transform` out of them — the `li`
carries the entrance animation.

To style any other `sc-*` element, give it a `class`. That is the sanctioned way in, and the only
way to beat theme typography on a title or price — a wrapper's `font-size` loses to a heading's
own rule. It is also the *only* way in: an authored tag never reaches the page. `<sc-price-amount>`
compiles to a block delimiter and renders as a bare `<span>`, so `.price sc-price-amount { … }`
matches nothing, silently. Preview reports both spellings of this mistake — `.sc-x` and `sc-x`.

**But use the class for painting, not positioning.** Where it lands varies by block:

| element | your class lands on |
|---|---|
| `sc-product-title` | the `<h4>` itself — the outermost thing the block renders |
| `sc-product-template` | the `<ul>` — the repeat parent |
| `sc-product-quick-view-button` | `div.wp-block-button__link`, **three levels in** |
| `sc-product-buy-button` | the outer `div.wp-block-button` wrapper — a background there paints a frame behind the theme's own button. The real `<button>` is `.wp-block-button__link` inside it, the one `wp-block-` class with no alternative; reach it as `.your-class :where(.wp-block-button__link)` |
| `sc-product-quantity` | a wrapper `div`. The bordered stepper is `.sc-quantity-selector` inside it, and a flex `stretch` on your row stops at the wrapper — set one explicit height on both it and the button |
| `sc-price-amount`, `sc-price-scratch-amount`, `sc-product-selected-price-*` | the bare `<span>` — and with no class of yours there is nothing else to reach |
| `sc-product-variant-pills` | one outer `div` per option, holding the `<label>` and a `.sc-pill-option__wrapper` whose children are the pills — a grid for the pills goes on `.pills … .sc-pill-option__wrapper`, not on `.pills` |
| `sc-product-price-choice-template` | the `.sc-choice` row itself, which the platform marks `.sc-choice--checked` and rings with its own blue `box-shadow` — draw your own indicator and that ring reads as a second border unless you `:where(.sc-choice) { box-shadow: none }` |

So colour, size, weight, radius and shadow are safe. Absolute positioning is not: positioning
`sc-product-quick-view-button` via its class moves the inner link while
`div.wp-block-buttons` and `div.wp-block-button` keep occupying space in the card, leaving a
gap you cannot close — and closing it would mean naming `.wp-block-buttons`, which rule 3
forbids.

**To position an `sc-*` element, wrap it in your own element and position that:**

```html
<div class="card__overlay">
    <sc-product-quick-view-button direct-add-to-cart="true"></sc-product-quick-view-button>
</div>
```

Read the rendered HTML from `preview-content` to see where a class actually landed before you
build layout on top of it.

### Design tokens: the four values a merchant will want to change

Put the page's identity in **one declaration block on your root wrapper**, under these exact
names, and reference the variables everywhere else. Nothing else in the stylesheet should carry a
literal font family or brand colour:

```css
.sc-ai-content .page {
    /* Values from get-content-vocabulary's design.tokens on this site. */
    --sc-doc-font-heading: var(--wp--preset--font-family--display);
    --sc-doc-font-body:    var(--wp--preset--font-family--body);
    --sc-doc-accent:       var(--wp--preset--color--primary);
    --sc-doc-radius:       12px;
}
.sc-ai-content .page__title  { font-family: var(--sc-doc-font-heading); }
.sc-ai-content .page__button { background: var(--sc-doc-accent); border-radius: var(--sc-doc-radius); }
```

Why this shape:

- **"Change the font to X" becomes a one-line `patch-content`,** not a hunt through the
  stylesheet. Same for the accent colour. A page whose brand is spread across forty rules cannot
  be restyled reliably by you or by anyone after you.
- **The defaults defer to the theme.** `design.tokens` holds `var(--wp--preset--…)` references to
  presets the theme really defines, so an untouched document follows the merchant's Global
  Styles. Take any other colour, font size or gap from `design` the same way. Only write a literal
  family or colour when the brief gives you one.
- **The editor will grow a panel for exactly these four names.** A document that declares them
  today gets that control for free; one that hard-codes fonts into rules does not.

Declare them on *your* root class, not on `.sc-ai-content` itself: a product page can carry two
documents (template plus page content), and two blocks on the same selector would overwrite each
other's tokens. Add tokens of your own beside these four whenever the design needs them — surface,
line, muted are common — but keep the four names as written. If the design has no heading font
distinct from body, set both to the same value rather than dropping one.

### Light and dark

**Do not use `prefers-color-scheme`.** The theme decides light or dark, not the OS, so that
query fires on a light page whenever the visitor's system is dark — black cards on white. Tint
from `currentColor` instead:

```css
.sc-ai-content .page {
    --surface: rgba(0, 0, 0, .055);                              /* fallback */
    --surface: color-mix(in srgb, currentColor 7%, transparent);  /* real value */
    --line: color-mix(in srgb, currentColor 14%, transparent);
    color: inherit;
}
```

Declare the `rgba()` first and the `color-mix()` second; a browser without `color-mix` keeps the
fallback. For muted text use `opacity`, not a colour.

**A `<button>` does not inherit `color`.** If you rely on inheritance anywhere, buttons need
`color: inherit` explicitly or their labels vanish.

**Fixed brand colours are fine** on panels you control the ground of — a violet hero with white
text is correct, because you set both.

## Interactivity

Documents carry no JavaScript. The `surecart/ai-content` store provides the behaviours a layout
needs, reached through directives.

```html
<div data-wp-interactive='{"namespace":"surecart/ai-content"}'
     data-wp-context='{"open":false}'>
    <button type="button"
            data-wp-on--click="actions.toggle"
            data-wp-bind--aria-expanded="context.open"
            data-wp-class--is-open="context.open">Refine</button>

    <div data-wp-bind--hidden="!context.open"
         data-wp-on-window--keydown="actions.closeOnEscape">
        ...
    </div>
</div>
```

Available: `actions.toggle`, `actions.open`, `actions.close`, `actions.select` (reads
`data-value`), `actions.closeOnEscape`, `state.isSelected`, and for carousels
`actions.railPrev`, `actions.railNext`, `callbacks.railInit`.

### Tabs

`actions.select` and `state.isSelected` are a tab set. Horizontal is a `flex` on the button row —
the mechanism does not care how the buttons are arranged, so there is no need for `<details>`,
radio inputs, grid tricks or a theme snippet.

```html
<div class="tabs" data-wp-interactive='{"namespace":"surecart/ai-content"}'
     data-wp-context='{"selected":"overview"}'>

    <div class="tabs__list" role="tablist">
        <button type="button" class="tabs__btn is-default" role="tab" data-value="overview"
                data-wp-on--click="actions.select"
                data-wp-class--is-on="state.isSelected"
                data-wp-bind--aria-selected="state.isSelected">Overview</button>
        <button type="button" class="tabs__btn" role="tab" data-value="specs"
                data-wp-on--click="actions.select"
                data-wp-class--is-on="state.isSelected"
                data-wp-bind--aria-selected="state.isSelected">Requirements</button>
    </div>

    <div class="tabs__panel is-default" role="tabpanel" data-value="overview"
         data-wp-class--is-on="state.isSelected">...</div>
    <div class="tabs__panel" role="tabpanel" data-value="specs"
         data-wp-class--is-on="state.isSelected">...</div>
</div>
```

```css
.sc-ai-content .tabs__list { display: flex; }                 /* horizontal */
.sc-ai-content .tabs__btn  { flex: 1 1 0; }
.sc-ai-content .tabs__panel { display: none; }
.sc-ai-content .tabs__panel.is-on { display: block; }
/* what shows before anything is clicked */
.sc-ai-content .tabs:not(:has(.tabs__panel.is-on)) .tabs__panel.is-default { display: block; }
```

Three things that will each cost you an afternoon:

- **`type="button"` is mandatory.** In a product template these buttons are inside the checkout
  form, and a button without a type submits it. Clicking a tab would place the order.
- **Bind a class, never `data-wp-bind--hidden`.** `state.isSelected` is computed in the browser;
  the server cannot resolve it, treats `!state.isSelected` as true, and ships `hidden` on *every*
  panel — so the section renders blank and only appears after the first click. Validation catches
  this, but recognise it if you see an empty panel area.
- **Give the default tab and panel a class of your own** (`is-default` above) and show it in CSS
  while nothing is selected. `:first-of-type` does not work: the first child of the container is
  the button row, not a panel.

`select` matches on `data-value`, so the same pattern is a filter row, a plan switcher or a
before/after toggle. There is no index-based `next`/`previous` yet, so a step-through with
sequential arrows is not expressible.

### Carousels and sliders

A product carousel is **CSS first**. `overflow-x: auto` plus scroll snapping is a real carousel —
touch swipe, trackpad, shift-scroll, keyboard — with no JavaScript and no accessibility debt:

```css
.sc-ai-content .rail {                 /* the scroller: your div */
    overflow-x: auto;
    overscroll-behavior-x: contain;
    scroll-snap-type: x proximity;
    scroll-behavior: smooth;           /* the ONLY place motion is decided */
    scrollbar-width: thin;
}
@media (prefers-reduced-motion: reduce) {
    .sc-ai-content .rail { scroll-behavior: auto; }
}
.sc-ai-content .rail__track {          /* the class on sc-product-template */
    display: grid;
    grid-auto-flow: column;
    grid-auto-columns: 230px;
    gap: 16px;
    list-style: none;
    margin: 0;
    padding: 0;
}
.sc-ai-content .rail__track > li { scroll-snap-align: start; margin: 0; }
```

Add prev/next only for the pointer affordance CSS cannot provide. The scroller must be **your
own element wrapping the list** — `overflow` belongs on a div you control, not on
`sc-product-template`:

```html
<div class="rail-region"
     data-wp-interactive='{"namespace":"surecart/ai-content"}'
     data-wp-context='{"atStart":true,"atEnd":true}'>

    <button type="button" class="rail-btn"
            data-wp-on--click="actions.railPrev"
            data-wp-bind--disabled="context.atStart"
            aria-label="Previous">‹</button>
    <button type="button" class="rail-btn"
            data-wp-on--click="actions.railNext"
            data-wp-bind--disabled="context.atEnd"
            aria-label="Next">›</button>

    <div class="rail" data-wp-init="callbacks.railInit">
        <sc-product-list per-page="12">
            <sc-product-template class="rail__track">
                ...
            </sc-product-template>
        </sc-product-list>
    </div>
</div>
```

Four things make this work, and it breaks if you change any of them:

- **`overflow` goes on your own div**, never on `sc-product-template`. That element becomes the
  `ul`; the scroller has to be something you own. The buttons find the scroller by measuring, so
  no marker attribute is needed — but there must be exactly one scrolling element in the region.
- **`data-wp-init="callbacks.railInit"` on the scroller**, and nothing else. It sets the opening
  state. There is deliberately no scroll handler to wire up.
- **Seed the context with both flags true.** A rail whose content fits has nothing to scroll, and
  reading as "at both ends" is what makes both buttons disable themselves instead of appearing
  live and doing nothing.
- **`scroll-behavior` in the CSS decides the animation**, not the buttons. Put
  `scroll-behavior: smooth` on the rail and turn it off under `prefers-reduced-motion`.

`railPrev` / `railNext` move just under one viewport and clamp at the ends. One thing to know:
the flags are recomputed on each press, so after a *manual* swipe or trackpad scroll a button can
be briefly stale until the next press corrects it. Someone swiping is not reaching for the
buttons, and the alternative — a live scroll listener — does not deliver reactive updates in this
runtime at all.

Style the disabled state so it reads as unavailable rather than broken:
`.rail-btn:disabled { opacity: .35; cursor: default }`.

**What this does not do, deliberately:** auto-advancing hero sliders. No timer, no autoplay, no
dots. If a brief asks for a rotating hero, say that it is not available and why — auto-advancing
carousels test badly, and a correct one needs pause-on-hover, pause-on-focus, reduced-motion
handling and an `aria-live` region, which is a component with its own tests rather than a
document primitive. Offer a static hero, or a rail the visitor drives.

Three things to know:

1. **One `data-wp-context` per region.** Each disclosure owns its own state, so several on a
   page never collide.
2. **The nearest `data-wp-interactive` ancestor wins.** Markup *inside* a SureCart block
   inherits that block's namespace — which is useful: a `<p>` inside `sc-product-list` can bind
   to its live state with `data-wp-bind--hidden="!state.loading"` and no namespace declaration
   at all. But if you want the document store in there, re-declare it.
3. **Directives set real attributes.** `data-wp-bind--hidden` sets `hidden`, so respect it:
   `.panel[hidden] { display: none; }` — do not let a `display: flex` override it.
4. **Bind state, never addresses.** `data-wp-bind--` is for `hidden`, `disabled`, `checked`,
   `aria-*`, `data-*` and similar. A binding to `href`, `src`, `srcdoc` or `innerHTML` is
   removed on save for anyone without `unfiltered_html`; write links as plain `href`s.

## Traps

| Symptom | Cause |
|---|---|
| Grid renders as one column | Styled `.class > ul` instead of `.class` — the loop's class is on the `<ul>` |
| Cards are black on a white page | `prefers-color-scheme` in the document |
| A button's label is invisible | `<button>` does not inherit `color` |
| Title shows the page name, not a product | Element is outside its required ancestor |
| An element renders nothing | Ancestor violation, or a product with no data for it |
| An attribute has no effect | Not in the vocabulary for that element — preview reports it |
| A list ignores how many products you asked for | Used `limit`; it is pre-v3 and dead. Use `per-page` |
| A curated list returns the whole catalogue | `include` without `type="custom"`, or `ids` instead of `include` |
| A curated row is in the wrong order | `include` selects, it never orders. There is no fix — say so |
| Card titles are enormous | No `level` on `sc-product-title`; it defaults to `h1` |
| A card jumps or flickers on hover | A `transform` of yours replacing the entrance animation's final value |
| A disclosure never opens | Directive on an `sc-*` element instead of a wrapper |
| A sort or pagination control does nothing | It is outside the `sc-product-list` it should control |
| A filtered URL points at the wrong list after an edit | URL keys come from document order; a section moved |
| Image slot shows a grey placeholder | Product has no featured image; design the slot to tolerate it |
| Hero image loads late | `loading="lazy"` above the fold |
| An image URL 404s | Asked for a WordPress size variant the attachment does not have |
| A CSS rule has no effect at all, and nothing is reported | The selector names an `sc-*` tag (`.row sc-product-quantity`); the tag never exists in the output. Give the element a class |
| A checked price choice shows a second, blue outline | The platform's own selection ring — a `box-shadow` on `.sc-choice--checked`. `:where(.sc-choice) { box-shadow: none }` if you draw your own |
| The quantity stepper is shorter than the button beside it | Its box is `.sc-quantity-selector`; a flex `stretch` on your row stops at the wrapper. One explicit height on both |
| The gallery is a tall blank box until the slider starts | `height` plus `auto-height="false"` on `sc-product-media`. Leave both off and let it measure the image |

## Choosing between similar elements

- **`sc-product-image` vs `sc-product-media`** — `image` is a single still. `media` is a
  gallery: it brings prev/next chrome and a lightbox, which is wrong for a decorative tile. Use
  `media` only where the merchant should be able to browse images. It does have `hide-empty`,
  which `image` lacks, but the gallery chrome is rarely worth it.
- **`sc-product-list-price` vs `sc-product-scratch-price`** — the current price and the crossed-out
  compare-at price. Put both in a row; scratch renders nothing when there is no comparison.
- **Add to cart on a card is `sc-product-quick-view-button`, not `sc-product-buy-buttons`.** The
  naming is misleading. `sc-product-buy-buttons` is only legal inside `sc-product-page`,
  `sc-product-quick-view` or `sc-sticky-purchase` — not inside the list loop. The card-level
  primitive is `sc-product-quick-view-button`, whose ancestor *is* `sc-product-template`, and
  with `direct-add-to-cart="true"` it adds straight to the cart with a real `aria-label` and
  keyboard handling. Check `ancestors` in the vocabulary rather than picking by name.
- **Never write `sc-product-quick-view`.** `sc-product-quick-view-button` adds the store's quick
  view dialog to the page once by itself. A copy in a card loop renders one dialog per card, and
  they all open together; the dialog's own design lives in the "Product Quick Add" template part.
- **Anything ending `-old`** does not appear in the vocabulary. If you see it elsewhere, ignore
  it — it is the legacy block system and does not belong in a document.
