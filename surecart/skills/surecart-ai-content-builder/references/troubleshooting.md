# Troubleshooting

## Setup

**"The abilities aren't there."** In order: the store must be connected (an API token exists),
the MCP Adapter plugin must be active, and **SureCart → Settings → MCP** must have abilities
enabled. `apply-content` additionally needs the edit tier on and the user to have
`publish_pages`; if edit abilities are off, `apply-content` is not registered at all and will
not appear in the tool list — the read abilities still will.

**"apply-content says permission denied."** It requires `publish_pages`. An author-level user
can preview but not apply.

## Problems reported by preview

Every message names the element and what to do. The ones worth extra context:

**`<x> must be inside <y>, or it will render empty or read the wrong data.`**
Not a warning. Outside its ancestor a product element either renders nothing or falls back to
the surrounding post — a product title outside a loop shows the page title. The server does not
enforce this (only the block editor does), which is why the compiler checks it.

**`<x> is not a SureCart element.`**
Invented tag. Its children are kept and the tag dropped. Re-read the vocabulary; do not retry
with a plausible variant.

**`<x> has no attribute "y".`**
Invented attribute, ignored. The vocabulary lists every real one with its type and enum.

**`y on <x> is left over from before v3 and the renderer ignores it.`**
A different thing from the above, and worse. The attribute is *real* — `block.json` declares it —
but nothing reads it at render time, so setting it validates clean and changes nothing. The
message names the replacement; use that. `limit` → `per-page`, `ids` → `include`.

**`type="y" is not a value <x> understands.`**
The attribute is a plain string with no declared enum, and the renderer compares it to specific
literals. Anything else falls through to the default — for `sc-product-list`, the whole
catalogue. The message lists the values that work.

**`<sc-product-list> ignores include unless type="custom"` / `type="custom" needs include`**
The two only work as a pair. Either alone returns the whole catalogue.

**`<sc-product-title> defaults to level 1.`**
Inside a repeater that is one `h1` per card at the theme's `h1` size. Set `level="3"` or `"4"`.

**`The class "x" is on <sc-product-list-content>.`**
Your grid or flex class is one element too high. `sc-product-list-content` renders a wrapper with
a single child; `sc-product-template` renders the list the cards are in. Move the class down and
the grid works.

> **Removed:** an earlier version warned that several product lists on a page shared one set of
> URL parameters, and told you to keep one list per page. That was false — the lists are
> namespaced by document position. If you have notes or a cached copy saying otherwise, ignore
> them; several interactive lists on a page is a supported layout.

**`style / data-* is not allowed on <x>.`**
Move it to a wrapping element. This is a rule, not a limitation — see the CSS section of the
authoring reference for why.

**`<x /> needs an explicit end tag.`**
Self-closing custom elements are not valid HTML. The compiler handles it, but a browser parsing
the same markup would nest every following sibling inside it.

**`</x> does not match the open <y>.`**
Overlapping tags. Fix the nesting.

## Problems the front end reports

A logged-in editor sees a red **AI Content Builder problems** notice above the page with the same
messages. Visitors see only an HTML comment. If a merchant reports that notice, the document was
applied without resolving preview — fix and re-apply with the same `document_id`.

## Rendering looks wrong but nothing is reported

**Read the rendered HTML from `preview-content` before you theorise.** `problems: []` means the
document parsed. It does not mean the page is right, and three of the four most common defects
are invisible to validation but obvious in the rendered output:

1. Your grid class landed on a wrapper `div` instead of the `ul` — check which element carries it
2. The list returned more items than you asked for — check the count of `<li>`
3. Card titles came out as `h1` — check the heading tag

Then it is CSS or structure. Work through the trap table in [`authoring.md`](authoring.md) — in
practice it is nearly always one of these:

1. Styled `.class > ul` when the loop's class is on the `<ul>` itself
2. `prefers-color-scheme` in the document
3. A `<button>` that needs `color: inherit`
4. A hover `transform` fighting the card's entrance animation
5. A selector that names an `sc-*` tag, or a class that landed on a wrapper rather than the
   element you meant — the *your class lands on* table in `authoring.md` has the known cases.
   Preview reports the tag spelling; the wrapper case shows only in the rendered HTML

**Do not create a scratch page to "see if it works."** `preview-content` (it renders by default)
answers the same question and writes nothing. If you already made one, `delete-content` trashes
it — never leave a merchant an orphan draft to find.

## The editor's Preview tab

A read-only view: merchants change wording and settings with Edit on page. It renders the *real page* with the unsaved document staged in a transient, so what it shows is
what production will show — real theme, real styles, real interactivity. Two consequences:

- **It needs a saved page.** A document that has never been applied has no URL to render, so
  Preview reports that and asks you to save the page once first.
- **It is not the same as `preview-content`.** That ability validates structure and writes
  nothing; the editor tab is a visual check for a person. Use the ability before applying; the
  tab is for the merchant afterwards.

## The editor's Source tab

It is WordPress's own code editor (the one behind Appearance → Theme File Editor), so it has
syntax highlighting, line numbers and bracket matching. If a merchant has turned syntax
highlighting off in their profile, it falls back to a plain textarea — that preference is
honoured rather than overridden.

The **Format** button re-indents the document. It refuses to act if re-indenting would change
what the page renders: reformatting HTML inserts whitespace, and in an inline context that is a
visible space. So the worst case is "nothing happened", never a document that quietly changed.

## Duplicated pages

Every `apply-content` with the same `document_id` replaces the same page — `created: false` in
the response confirms it. If you got a duplicate, the second call used a different
`document_id`. Use `list-content` to find both, keep one, and trash the other in wp-admin.

## The document I edit is not the one that's live

Read it back with `list-content` before editing. A merchant can change wording and settings
with Edit on page, so a document rebuilt from your own memory of it will discard their work.
