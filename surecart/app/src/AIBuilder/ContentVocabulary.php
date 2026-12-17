<?php

namespace SureCart\AIBuilder;

use SureCart\AIBuilder\Vocabulary\CustomerDashboard;

/**
 * The element vocabulary an AI Content Builder document may use.
 */
class ContentVocabulary {
	/**
	 * Element tag prefix.
	 *
	 * @var string
	 */
	const TAG_PREFIX = 'sc-';

	/**
	 * Block namespace the prefix resolves to.
	 *
	 * @var string
	 */
	const BLOCK_NAMESPACE = 'surecart/';

	/**
	 * Attributes WordPress injects into every block from its `supports` declaration.
	 *
	 * @var array
	 */
	const SUPPORT_ATTRIBUTES = array(
		'align',
		'anchor',
		'ariaLabel',
		'backgroundColor',
		'borderColor',
		'className',
		'fontFamily',
		'fontSize',
		'gradient',
		'layout',
		'lock',
		'metadata',
		'shadow',
		'style',
		'textColor',
	);

	/**
	 * Authored attributes available on every element, from block supports.
	 *
	 * @var array
	 */
	const UNIVERSAL_ATTRIBUTES = array(
		'class' => 'className',
		'id'    => 'anchor',
	);

	/**
	 * Ancestors that define a scope, in the order they should be offered.
	 *
	 * @var array
	 */
	const SCOPES = array(
		'product-page'     => 'surecart/product-page',
		'product-list'     => 'surecart/product-list',
		'cart'             => 'surecart/cart',
		'checkout'         => 'surecart/checkout',
		'instant-checkout' => 'surecart/instant-checkout-form',
		'dashboard'        => 'surecart/dashboard',
	);

	/**
	 * Older blocks offered whole, so checkout and account pages can be designed: the document lays
	 * out around them, and their own UI renders inside shadow DOM the document cannot style. Each maps
	 * to the block attributes it publishes; null publishes all of them.
	 *
	 * @var array
	 */
	const EMBEDDED_BLOCKS = array(
		'surecart/checkout-form'             => array(),
		'surecart/customer-dashboard-button' => null,
		'surecart/dashboard-area'            => null,
		'surecart/customer-orders'           => null,
		'surecart/customer-subscriptions'    => null,
		'surecart/customer-downloads'        => null,
		'surecart/customer-invoices'         => null,
		'surecart/customer-licenses'         => null,
		'surecart/customer-payment-methods'  => null,
		'surecart/customer-billing-details'  => null,
		'surecart/customer-shipping-address' => null,
		'surecart/wordpress-account'         => null,
		'core/query-title'                   => array( 'level', 'textAlign' ),
		'core/term-description'              => array( 'textAlign' ),
	);

	/**
	 * Core blocks offered under a SureCart name, with what they mean in a document. A collection
	 * template has no SureCart element for the viewed collection's own name and description.
	 *
	 * @var array Tag => [ block, description, fixed attributes ].
	 */
	const CORE_ELEMENTS = array(
		'sc-collection-title'       => array(
			'core/query-title',
			'The name of the collection being viewed. Only for a collection template.',
			array(
				'type'       => 'archive',
				'showPrefix' => false,
			),
		),
		'sc-collection-description' => array( 'core/term-description', 'The description of the collection being viewed. Only for a collection template.', array() ),
	);

	/**
	 * Where next-gen block metadata is built to.
	 *
	 * @var string
	 */
	const NEXT_GEN_GLOB = '/packages/blocks-next/build/blocks/**/block.json';

	/**
	 * Extra attributes the compiler accepts on an element beyond its block schema.
	 *
	 * @var array
	 */
	const EXTRA_ATTRIBUTES = array(
		'surecart/checkout-form' => array(
			'form' => array(
				'type'        => 'number',
				'description' => 'The checkout form to show, by its id. Omit it for the store\'s own checkout form.',
			),
		),
		'surecart/product-list'  => array(
			'per-page'   => array(
				'type'        => 'number',
				'description' => 'How many products this list shows.',
			),
			'offset'     => array(
				'type'        => 'number',
				'description' => 'Skip this many products. Use it to give a second list on the page different stock.',
			),
			'order'      => array(
				'type'        => 'string',
				'enum'        => array( 'asc', 'desc' ),
				'description' => 'Sort direction.',
			),
			'order-by'   => array(
				'type'        => 'string',
				'enum'        => array( 'date', 'title', 'price', 'rand' ),
				'description' => 'What to sort on.',
			),
			'search'     => array(
				'type'        => 'string',
				'description' => 'Restrict the list to a search term.',
			),
			'include'    => array(
				'type'        => 'array',
				'description' => 'Show only these products. Comma-separated SureCart product ids (id in list-products) or WordPress post ids (wp_post_id). Requires type="custom". Selects which products, never their order; an id that matches no published product is reported and left out.',
			),
			'collection' => array(
				'type'        => 'array',
				'description' => 'Show only products in these collections. Comma-separated slugs, names or term ids — call list-product-collections for this store\'s slugs. This is how you build a category section; collection-id does not work.',
			),
		),
	);

	/**
	 * Attributes `block.json` still declares that the runtime no longer reads.
	 *
	 * @var array
	 */
	const DEPRECATED_ATTRIBUTES = array(
		'surecart/product-list' => array(
			'limit'         => array(
				'use'    => 'per-page',
				'reason' => 'is left over from before v3 and nothing reads it when the page renders',
			),
			'ids'           => array(
				'use'    => 'include',
				'reason' => 'is left over from before v3 and nothing reads it when the page renders',
			),
			'collection-id' => array(
				'use'    => 'collection',
				'reason' => 'only works for the sc_product_collection shortcode — the product loop is never given it, and it expects a platform id rather than a slug',
			),
		),
	);

	/**
	 * Values a renderer understands that `block.json` does not declare.
	 *
	 * @var array
	 */
	const SEMANTIC_ENUMS = array(
		'surecart/product-list'              => array(
			'type' => array( 'all', 'custom', 'featured' ),
		),
		// Any other value renders an empty button: the view only tests for these three.
		'surecart/product-review-add-button' => array(
			'button-type' => array( 'text', 'icon', 'both' ),
		),
	);

	/**
	 * Where the icon set lives, relative to the dist directory.
	 *
	 * @var string
	 */
	const ICON_GLOB = '/icon-assets/*.svg';

	/**
	 * Memoized catalogue.
	 *
	 * @var array|null
	 */
	protected $elements = null;

	/**
	 * Memoized icon names.
	 *
	 * @var array|null
	 */
	protected $icons = null;

	/**
	 * Memoized per-tag lookups, for the compiler's hot path.
	 *
	 * @var array
	 */
	protected $lookups = array();

	/**
	 * Memoized set of next-gen block names, shared because it is read from disk.
	 *
	 * @var array|null
	 */
	protected static $next_gen = null;

	/**
	 * The customer dashboard's part of the vocabulary, made when first needed.
	 *
	 * @var CustomerDashboard|null
	 */
	protected $dashboard = null;

	/**
	 * Every element, keyed by authored tag name.
	 *
	 * @param string $scope Optional scope key from `SCOPES`, or 'root' for elements with no required ancestor.
	 * @return array
	 */
	public function all( $scope = '' ) {
		if ( null === $this->elements ) {
			$this->elements = $this->build();
		}

		if ( empty( $scope ) ) {
			return $this->elements;
		}

		if ( 'root' === $scope ) {
			return array_filter(
				$this->elements,
				function ( $element ) {
					// Dashboard blocks need no ancestor but only render in the dashboard, so they have their own scope.
					return empty( $element['ancestors'] ) && ! CustomerDashboard::owns( $element['block'] );
				}
			);
		}

		// Its blocks need no ancestor, so the scope is the template's own list rather than a subtree.
		if ( 'customer-dashboard' === $scope ) {
			return array_filter(
				$this->elements,
				function ( $element ) {
					return CustomerDashboard::inScope( $element['block'] );
				}
			);
		}

		$block = self::SCOPES[ $scope ] ?? null;

		if ( ! $block ) {
			return array();
		}

		$tag = $this->tagName( $block );

		// Only the scope's own element and its descendants.
		return array_filter(
			$this->elements,
			function ( $element ) use ( $tag ) {
				return $element['tag'] === $tag || in_array( $tag, $element['ancestors'], true );
			}
		);
	}

	/**
	 * A browsable index: what each element is and where it goes, without its attributes.
	 *
	 * @param string $scope Optional scope key.
	 * @return array
	 */
	public function index( $scope = '' ) {
		return array_values(
			array_map(
				function ( $element ) {
					return array(
						'tag'        => $element['tag'],
						'title'      => $element['title'],
						'ancestors'  => $element['ancestors'],
						'repeats'    => $element['repeats'],
						'attributes' => array_keys( $element['attributes'] ),
					);
				},
				$this->all( $scope )
			)
		);
	}

	/**
	 * One element, or null when the tag is not offered.
	 *
	 * @param string $tag The authored tag name.
	 * @return array|null
	 */
	public function get( $tag ) {
		$tag = strtolower( (string) $tag );

		if ( array_key_exists( $tag, $this->lookups ) ) {
			return $this->lookups[ $tag ];
		}

		$name = $this->blockName( $tag );
		$type = \WP_Block_Type_Registry::get_instance()->get_registered( $name );

		$this->lookups[ $tag ] = $type && $this->offered( $name, $type ) ? $this->describe( $tag, $type ) : null;

		return $this->lookups[ $tag ];
	}

	/**
	 * The offered tags closest to one that is not offered.
	 *
	 * @param string $tag   The tag that was not found.
	 * @param int    $limit How many to suggest.
	 * @return array
	 */
	public function nearestTags( $tag, $limit = 4 ) {
		$tag = strtolower( (string) $tag );

		// Rank on the last word (the noun) before edit distance, which alone pairs price with page.
		$parts = explode( '-', $tag );
		$noun  = (string) end( $parts );

		$scored = array();

		foreach ( $this->tags() as $candidate ) {
			$shares_noun          = '' !== $noun && false !== strpos( $candidate, '-' . $noun );
			$scored[ $candidate ] = ( $shares_noun ? 0 : 1000 ) + levenshtein( $tag, $candidate );
		}

		asort( $scored );

		return array_slice( array_keys( $scored ), 0, $limit );
	}

	/**
	 * Every valid tag name.
	 *
	 * @return array
	 */
	public function tags() {
		return array_keys( $this->all() );
	}

	/**
	 * The available scope keys.
	 *
	 * @return array
	 */
	public function scopes() {
		return array_merge( array( 'root', 'customer-dashboard' ), array_keys( self::SCOPES ) );
	}

	/**
	 * Block name for an authored tag.
	 *
	 * @param string $tag The authored tag name.
	 *
	 * @return string
	 */
	public function blockName( $tag ) {
		$tag = strtolower( $tag );

		return self::CORE_ELEMENTS[ $tag ][0] ?? self::BLOCK_NAMESPACE . substr( $tag, strlen( self::TAG_PREFIX ) );
	}

	/**
	 * Authored tag name for a block name.
	 *
	 * @param string $block_name The block name.
	 *
	 * @return string
	 */
	public function tagName( $block_name ) {
		foreach ( self::CORE_ELEMENTS as $tag => $element ) {
			if ( $element[0] === $block_name ) {
				return $tag;
			}
		}

		return self::TAG_PREFIX . str_replace( self::BLOCK_NAMESPACE, '', (string) $block_name );
	}

	/**
	 * Attributes a core element always carries, whatever the author wrote.
	 *
	 * @param string $tag The authored tag name.
	 * @return array
	 */
	public function fixedAttributes( $tag ) {
		return self::CORE_ELEMENTS[ strtolower( $tag ) ][2] ?? array();
	}

	/**
	 * Every icon name `sc-icon` can actually render.
	 *
	 * @return array
	 */
	public function icons() {
		if ( null !== $this->icons ) {
			return $this->icons;
		}

		$files = glob( SURECART_DIST_DIR . self::ICON_GLOB );

		$this->icons = array_map(
			function ( $file ) {
				return basename( $file, '.svg' );
			},
			(array) $files
		);

		sort( $this->icons );

		return $this->icons;
	}

	/**
	 * Icon names closest to a misspelling, for a did-you-mean.
	 *
	 * @param string $name  The name given.
	 * @param int    $limit How many to suggest.
	 *
	 * @return array
	 */
	public function nearestIcons( $name, $limit = 5 ) {
		$icons = $this->icons();

		if ( empty( $icons ) ) {
			return array();
		}

		$scored = array();

		foreach ( $icons as $icon ) {
			$scored[ $icon ] = levenshtein( (string) $name, $icon );
		}

		asort( $scored );

		return array_slice( array_keys( $scored ), 0, $limit );
	}

	/**
	 * The authored (kebab-case) name for a block attribute.
	 *
	 * @param string $name The block attribute name.
	 * @return string
	 */
	public function authoredName( $name ) {
		$name = preg_replace( '/([a-z0-9])([A-Z])/', '$1-$2', (string) $name );

		return strtolower( str_replace( '_', '-', (string) $name ) );
	}

	/**
	 * Resolve an authored attribute name back to its block attribute name.
	 *
	 * @param string $authored The authored name.
	 * @param array  $schema   The block's attribute schema.
	 *
	 * @return string|null
	 */
	public function resolveAttribute( $authored, $schema ) {
		$candidates = array(
			$authored,
			str_replace( '-', '_', $authored ),
			lcfirst( str_replace( ' ', '', ucwords( str_replace( '-', ' ', $authored ) ) ) ),
		);

		foreach ( $candidates as $candidate ) {
			if ( isset( $schema[ $candidate ] ) ) {
				return $candidate;
			}
		}

		return null;
	}

	/**
	 * The grammar of the authoring format.
	 *
	 * @return array
	 */
	public function rules() {
		return array(
			'tag_prefix'                    => self::TAG_PREFIX,
			'explicit_end_tags'             => __( 'Every sc-* element needs an explicit end tag. Self-closing custom elements are not valid HTML, and a browser parser nests every following sibling inside them.', 'surecart' ),
			'no_style_attribute'            => __( 'Do not put style on an sc-* element. Wrap it and style the wrapper, so your CSS never depends on the block\'s internal markup.', 'surecart' ),
			'no_directives'                 => __( 'Do not put data-wp-* directives on an sc-* element. Put them on a wrapping element, for the same reason.', 'surecart' ),
			'css_scope'                     => __( 'Scope all CSS under .sc-ai-content. Prefer your own wrappers and classes, and give an sc-* element a class of your own rather than reaching for it by tag: sc-* tags and wp-block-* classes are markup that changes between releases. Some inner chrome has no other hook, though — the gap between price choices lives on .sc-choices, the card border on .sc-choice — so when your own class cannot reach it, name the sc- class rather than counting divs: .yours > div > div breaks the moment a wrapper is added. Wrap those selectors in :where() to keep specificity at zero, so a future release restyling its own element wins instead of fighting you. The li the product loop generates cannot take a class at all: .your-grid > li is how you reach an individual card.', 'surecart' ),
			'class_on_root'                 => __( 'A class on an sc-* element is for painting, not positioning. It reaches the rendered output, but which element it lands on varies by block: the heading for sc-product-title, the ul for sc-product-template, and three levels in for sc-product-quick-view-button. Colour, size, weight and shadow are safe; absolute positioning is not, because the unclassed outer wrappers keep taking up space. To position an sc-* element, wrap it in your own element and position that. Read the rendered HTML from preview-content to see where a class landed.', 'surecart' ),
			'transform_traps'               => __( 'Two things to know about transform. The card entrance animation composes with your own transform, so positioning a card with one is fine. But any transform, filter, backdrop-filter or contain on an element makes it the containing block for position:fixed descendants — so a modal opened from inside it, like the review form or quick view, is positioned and hit-tested against that box instead of the viewport and appears unclickable. Keep transform-family properties and scroll-driven animations off the ancestors of anything that opens a dialog.', 'surecart' ),
			'no_color_scheme'               => __( 'Do not use prefers-color-scheme. On a WordPress page the theme decides light or dark, not the operating system, and SureCart\'s own Light or Dark Mode is design.store.mode. Tint surfaces from currentColor (color-mix) and let text inherit.', 'surecart' ),
			'no_web_fonts'                  => __( 'Never load a font from another address: no @import and no <link>. It is reported as a problem, because it sends every visitor to that server and can change after it is checked. Use a family from design.font_families, which the site already serves. When that list is empty or has nothing close to the brief, use a system stack with the same feel (ui-serif, Georgia, serif for a classic serif; ui-rounded, system-ui, sans-serif for a soft sans; ui-monospace, monospace for a technical look), and tell the merchant the exact font has to be added to the site first.', 'surecart' ),
			'no_script'                     => __( 'A document never contains a script tag, and this is a security boundary rather than a style rule: a script in a document runs for every visitor, which is exactly what WordPress withholds from users without unfiltered_html, so it is removed for them when the document is saved. Use the surecart/ai-content namespace instead: actions.toggle, open, close, select, closeOnEscape, state.isSelected, and for carousels actions.railPrev, actions.railNext with callbacks.railInit. Anything beyond that vocabulary belongs in a theme or plugin script scoped to your own classes.', 'surecart' ),
			'icons'                         => __( 'Draw an icon with <sc-icon icon-name="…"></sc-icon> — arrow-right, chevron-left and the rest of the names `elements` lists for it — never an inline <svg>. SVG can carry script, so an inline one is turned into visible text for anyone who saves the document without unfiltered_html, and it is reported as a problem for everyone else. A decorative shape that is not in the icon set belongs in CSS: a pseudo-element, clip-path or a gradient.', 'surecart' ),
			'carousels_are_css'             => __( 'Build a carousel with CSS: overflow-x auto and scroll-snap on your own wrapper div gives swipe, trackpad and keyboard scrolling with no JavaScript. Put the overflow on your div — never on sc-product-template, which becomes the list itself. For prev/next, bind actions.railPrev and actions.railNext to buttons, put data-wp-init="callbacks.railInit" on the scrolling div, seed the region context with atStart and atEnd both true, and let scroll-behavior in your CSS decide whether the movement animates.', 'surecart' ),
			'review_form_is_a_dialog'       => __( 'sc-product-review-form is a dialog, not an inline form. It renders a closed overlay that occupies no space, and sc-product-review-add-button is what opens it. Place it anywhere in the document — but do not give it a heading or a panel of its own, because a heading over a closed dialog reads as a section that failed to load.', 'surecart' ),
			'attribute_values'              => __( 'Quote every attribute value, and do not use a > inside one.', 'surecart' ),
			'size_every_list'               => __( 'Put per-page on every sc-product-list, sized to the row you are designing — usually 3 to 8. A list with no per-page renders 15, which was fine when a shop page had one list and is not when it has six: 90 product cards is about 1.8 MB of HTML and enough PHP memory to take wp-admin down while the front end still loads, so the merchant meets the bug as a broken editor rather than a slow page. Note that `limit` is not the way to do this — it is ignored, and a list that only had `limit` is an unbounded list.', 'surecart' ),
			'lists_are_isolated'            => __( 'Several interactive product lists on one page is supported. Each gets its own URL keys from its position in the document — the first uses products-page and products-order, the second products-1-page, and so on — so paginating or filtering one does not move the others.', 'surecart' ),
			'controls_inside'               => __( 'A search, sort, filter or pagination element must sit inside the sc-product-list it controls. Those elements read which list they belong to from where they are rendered, so one placed outside a list controls whichever list rendered last, or nothing.', 'surecart' ),
			'tabs_and_panels'               => __( 'Tabs, filter rows and step-throughs are built from actions.select and state.isSelected, and they need no JavaScript. Seed the wrapper with the data-value that should start open — data-wp-context=\'{"selected":"first"}\' when the first tab is data-value="first" — or with a value no tab carries, like "none", to start with everything closed. Put data-wp-context=\'{"selected":"first"}\' on a wrapper, give every tab button and every panel a matching data-value, and bind data-wp-on--click="actions.select" on the buttons. Lay the buttons out with flex for a horizontal strip — the mechanism does not care how they are arranged. Two things to get right: buttons inside a product template are inside the checkout form, so they must be type="button" or clicking one submits the order; and bind data-wp-class--, never data-wp-bind--hidden, because state.isSelected is evaluated in the browser and the server cannot resolve it, so hidden would be applied to every panel and the section renders blank until the first click. Mark the default tab and panel with a class of your own and show it in CSS while nothing is selected: .tabs:not(:has(.panel.is-on)) .panel.is-default{display:block}.', 'surecart' ),
			'injected_layout'               => __( 'WordPress adds is-layout-flow to sc-product-template and to your own containers, which brings :where(.is-layout-flow) > * { margin-block-start: 24px }. That margin is why a collapsed panel with max-height:0 still leaves a gap, and why a rail can look empty — the ul stacks its cards full width until you give it a display of your own. Set display and gap on your own class for any container you lay out, and margin-block-start:0 on its children if you do not want the inherited spacing.', 'surecart' ),
			'list_order_matters'            => __( 'The URL keys come from document order, so moving a list past another changes which keys it answers to. A shared or bookmarked filtered URL will point at a different list after you reorder sections.', 'surecart' ),
			'variant_selector_shape'        => __( 'sc-product-variant-pills renders pills or a native select, and the document does not decide which — the merchant does, per option, in the product\'s variant settings. So an option set to dropdown comes out as <select class="sc-form-select"> from the same element that gives pills elsewhere, and there is no attribute to override it: a design that assumes one shape will meet the other on a real store. Style both, and never build a custom dropdown around this element — wrapping it in your own data-wp-interactive is what breaks it.', 'surecart' ),
			'related_list_size'             => __( 'sc-product-list-related is sized with limit, not per-page. It is the one exception to per-page: the block only reads limit, and per-page on it does nothing.', 'surecart' ),
			'theme_styles_bare_tags'        => __( 'A bare HTML tag inherits the active theme, and the theme usually wins because the document never said otherwise. Reset what you use, scoped under .sc-ai-content: a table and its th/td arrive with a full 1px grid nobody asked for, a button carries a background and box-shadow, a select gets a fixed height that clips descenders, headings and links take the theme colour and family. None of this errors and none of it appears in a preview against a different theme — it just looks like the design was never applied. Style your own wrapper or class and set border, background, box-shadow, color and font explicitly on any bare tag you rely on.', 'surecart' ),
			'design_tokens'                 => __( 'Declare the page\'s identity once, as CSS custom properties on your root wrapper, under exactly these names: --sc-doc-font-heading, --sc-doc-font-body, --sc-doc-accent, --sc-doc-radius. Reference them everywhere else, and keep literal font families and brand colours out of every other rule. Default each one to the theme using the values in `design.tokens`, and when you need another colour, font, size or gap, take its var() from `design` rather than guessing a preset name — a guessed slug resolves to nothing and falls back silently. Only write a literal value when the brief gives you one. This is what makes "change the font" a one-line patch instead of a search of the stylesheet, lets an untouched page follow the merchant\'s Global Styles, and is the contract the editor\'s design controls are built on, so a document written this way gets them without being rewritten. Declare them on your own class, not on .sc-ai-content: two documents on one page would otherwise overwrite each other\'s values.', 'surecart' ),
			'default_open_needs_css'        => __( 'Seeding data-wp-context with a selected value does not open anything on first paint. state.isSelected is resolved in the browser and the element it measures is not attached yet on the first pass, so nothing is marked open until the shopper clicks. Every collapsible group needs the CSS fallback, not just tabs: mark the row that should start open with a class of your own and show it while nothing is selected — .group:not(:has(.panel.is-on)) .panel.is-default{display:block}, plus the same trick for the button and its chevron. A group meant to start fully closed needs no fallback; seed it with a value no item carries.', 'surecart' ),
			'element_names_are_not_classes' => __( 'An element name is not a class name. <sc-product-media> renders with the class wp-block-surecart-product-media, so a rule written for .sc-product-media matches nothing, is dropped, and leaves the page looking unstyled with no error anywhere. Style your own class or wrapper. Real inner classes like .sc-choice and .sc-choices do exist and may be named when nothing of yours can reach the same element.', 'surecart' ),
			'variant_swatches'              => __( 'sc-product-variant-pill is a container, so a variant selector is not limited to text pills. Put sc-product-variant-pill-image and sc-product-variant-pill-label inside it and each choice becomes an image swatch with a caption — this is how a flavour or colour picker is built. Leave the pill empty and it renders the option value as text, which is the right choice for sizes. The swatch image is whichever gallery image the merchant tagged with that option value, the same tag that already swaps the main image on selection, so an untagged option renders no image and needs the label to stay selectable. Do not put a link or a button inside a pill: the pill is the control.', 'surecart' ),
			'price_choice_rows'             => __( 'A price chooser can hold more than one sc-product-price-choice-template, each with a `for` naming the prices it applies to — for="recurring" and for="one-time". That is how a subscribe-and-save row carries its own savings copy and benefit list while the one-off row stays a bare price. One row with no `for` still renders for every price, so existing pages are unaffected. The trap is that a price no row names renders nothing at all, so scope the rows in pairs or leave one unscoped.', 'surecart' ),
			'sticky_bar'                    => __( 'sc-sticky-purchase can be composed and laid out like any other container. It reveals itself once the page\'s buy button scrolls out of view, with no attribute to set — so leave show-sticky-purchase-button off the buy button. Turning that on renders SureCart\'s own bar as well and you get two, overlapping. Put a buy button inside your bar, or it has nothing to act on.', 'surecart' ),
			'instant_checkout'              => __( 'With destination="instant-checkout" the document is the whole buy link page for one product, and its template already wraps it in sc-instant-checkout-form — so leave the form out, as you leave sc-product-page out of a product template. Keep sc-checkout-email, sc-checkout-payment, sc-checkout-submit and sc-checkout-form-errors (the only place a declined payment is explained); the rest (name, phone, address, coupon, order bumps, totals, terms) are yours to place, order and drop. sc-checkout-order-bumps shows nothing without an sc-checkout-order-bump-template holding at least sc-checkout-order-bump-title; the card adds its own add button. The block lays out bumps but does not create them: set up the offer with create-bump, or it stays hidden. Every sc-checkout-* element must sit inside the form, which the template guarantees. For the product column use an sc-product-page with no product id: the template supplies the product, the checkout line item follows its price chooser and variant pills, and a buy button inside it would add to a cart the shopper never sees, so leave buy buttons out. sc-checkout-line-items, sc-checkout-subtotal, sc-checkout-tax and sc-checkout-total render a bare row around their children and show nothing on their own: give line items their sc-checkout-line-item-* parts (image, title, amount and so on) and each row its -label and -amount, and wrap each label and amount pair in your own flex row with justify-content:space-between, or they stack like plain text. The page has no theme header or footer; add sc-buy-logo and sc-buy-customer-dropdown yourself if you want them. Buttons you add inside the page are inside the checkout form, so give them type="button" or they place the order. Never add a raw form, input, select or textarea: the checkout sends only its own fields, so use sc-checkout-input, sc-checkout-textarea or sc-checkout-checkbox for extra details. The page\'s colours are four tokens the form already sets from the store\'s Light or Dark Mode (design.store.mode): --sc-doc-bg, --sc-doc-text, --sc-doc-surface and --sc-doc-border. Use var() of them for your own backgrounds, text and borders instead of literal colours, and the page follows the store\'s mode. Every field, alert, card and menu paints from them, and so do the page around your document and the order-complete dialog, which render outside it. For a design with colours of its own, set the four on :where(.sc-instant-checkout-form), the form that wraps your document, and not on your root class: a value declared inside the document never reaches the dialog or the page around it. To recolour only the fields, set --sc-input-background-color, --sc-input-border-color and --sc-input-border-color-focus on your root class (text follows your color).', 'surecart' ),
			'customer_dashboard'            => $this->dashboard()->rule(),
			'slotted_controls'              => __( 'The quantity stepper buttons take content too: put anything inside sc-product-quantity-input-increase or -decrease and it replaces the default plus and minus glyph. Leave them empty for the stock icons. The same rule holds throughout — an empty control element keeps its default, and a filled one renders what you gave it.', 'surecart' ),
		);
	}

	/**
	 * The customer dashboard's part of the vocabulary.
	 *
	 * @return CustomerDashboard
	 */
	protected function dashboard() {
		if ( null === $this->dashboard ) {
			$this->dashboard = new CustomerDashboard();
		}
		return $this->dashboard;
	}

	/**
	 * What the format cannot express.
	 *
	 * @return array
	 */
	public function limits() {
		return array(
			__( 'No wishlist or favourites. SureCart has no such concept, so a heart control on a card would do nothing.', 'surecart' ),
			__( 'No media upload. Every image comes from a product, or from a URL already in the Media Library.', 'surecart' ),
			__( 'No sorting by name. A list sorts by date, title, price or at random; the storefront\'s own sort control offers the same set. There is no popularity or best-selling order.', 'surecart' ),
			__( 'No custom JavaScript inside a document. Disclosure, tabs, dismissal and a swipeable carousel are all available through the surecart/ai-content namespace; anything else needs a theme or plugin script.', 'surecart' ),
			__( 'No auto-advancing hero slider. A visitor-driven carousel is available, but nothing rotates on a timer — a correct autoplay carousel needs pause-on-hover, pause-on-focus, reduced-motion handling and a live region, which belongs in a tested component rather than a document. Offer a static hero or a rail instead.', 'surecart' ),
			__( 'No lightbox or modal, except the product quick view. There is no generic overlay primitive.', 'surecart' ),
			__( 'A product with no featured image renders SureCart\'s placeholder, which the document cannot restyle.', 'surecart' ),
			__( 'No hand-picked ordering. type="custom" with include selects which products appear but not the order they appear in — the list always sorts by order-by, because the query sets a sort before it would fall back to the given order.', 'surecart' ),
			__( 'No guaranteed image sizes. A product image renders at whatever WordPress sizes exist for that attachment, and a store whose images predate a size change will not have them all.', 'surecart' ),
			__( 'Checkout and the customer dashboard are embedded whole (sc-checkout-form, sc-dashboard-area and its sc-customer-* sections). Design the page around them — columns, headings, trust and help copy — but their fields, buttons and tables render in shadow DOM a document cannot restyle. A product\'s instant checkout (buy link) page is the exception: it is built from sc-checkout-* elements you lay out and style like any other, with destination "instant-checkout". So is the customizable customer dashboard, built from its own sc-customer-* blocks with destination "customer-dashboard" (see rules.customer_dashboard).', 'surecart' ),
			__( 'No colour-chip swatches. A variant swatch is a gallery image tagged with the option value; there is nowhere to store a colour for an option, so a palette of plain colour squares cannot be built. Tag a photo of each colourway instead.', 'surecart' ),
		);
	}

	/**
	 * Build the advertised catalogue.
	 *
	 * @return array
	 */
	protected function build() {
		$elements = array();

		foreach ( \WP_Block_Type_Registry::get_instance()->get_all_registered() as $name => $type ) {
			if ( ! $this->offered( $name, $type ) ) {
				continue;
			}

			$tag              = $this->tagName( $name );
			$elements[ $tag ] = $this->describe( $tag, $type );
		}

		ksort( $elements );

		return $elements;
	}

	/**
	 * Describe one block as a vocabulary entry.
	 *
	 * @param string         $tag  The authored tag name.
	 * @param \WP_Block_Type $type The block type.
	 *
	 * @return array
	 */
	protected function describe( $tag, $type ) {
		return array(
			'tag'         => $tag,
			'block'       => $type->name,
			'title'       => (string) ( $type->title ?? '' ),
			'description' => (string) ( self::CORE_ELEMENTS[ $tag ][1] ?? $type->description ?? '' ),
			'ancestors'   => array_map( array( $this, 'tagName' ), (array) ( $type->ancestor ?? array() ) ),
			'parent'      => array_map( array( $this, 'tagName' ), (array) ( $type->parent ?? array() ) ),
			'repeats'     => (bool) preg_match( '/-template$/', (string) $type->name ),
			'embedded'    => array_key_exists( $type->name, self::EMBEDDED_BLOCKS ),
			'attributes'  => $this->attributes( $type ),
		);
	}

	/**
	 * Whether a block is in the catalogue: a next-gen SureCart block, or one embedded whole.
	 *
	 * @param string         $name The block name.
	 * @param \WP_Block_Type $type The block type.
	 * @return bool
	 */
	protected function offered( $name, $type ) {
		if ( array_key_exists( $name, self::EMBEDDED_BLOCKS ) ) {
			return true;
		}

		if ( 0 !== strpos( $name, self::BLOCK_NAMESPACE ) || ContentBlockService::BLOCK_NAME === $name ) {
			return false;
		}

		return $this->isNextGen( $name, $type, $this->nextGenBlockNames() );
	}

	/**
	 * Whether a block belongs to the next-gen system.
	 *
	 * @param string         $name     The block name.
	 * @param \WP_Block_Type $type     The block type.
	 * @param array          $next_gen Known next-gen block names.
	 * @return bool
	 */
	protected function isNextGen( $name, $type, $next_gen ) {
		if ( ! empty( $next_gen ) ) {
			return isset( $next_gen[ $name ] );
		}

		if ( preg_match( '/-old$/', $name ) ) {
			return false;
		}

		return ! empty( $type->supports['interactivity'] );
	}

	/**
	 * Read the next-gen block names from the built metadata.
	 *
	 * @return array Block name => true.
	 */
	protected function nextGenBlockNames() {
		if ( null !== self::$next_gen ) {
			return self::$next_gen;
		}

		self::$next_gen = array();

		foreach ( (array) glob( SURECART_PLUGIN_DIR . self::NEXT_GEN_GLOB ) as $file ) {
			$data = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

			if ( ! empty( $data['name'] ) ) {
				self::$next_gen[ $data['name'] ] = true;
			}
		}

		return self::$next_gen;
	}

	/**
	 * The authored attributes of one element.
	 *
	 * @param \WP_Block_Type $type The block type.
	 *
	 * @return array
	 */
	protected function attributes( $type ) {
		$attributes = array();

		foreach ( array_keys( self::UNIVERSAL_ATTRIBUTES ) as $universal ) {
			$attributes[ $universal ] = array(
				'name'        => $universal,
				'type'        => 'string',
				'description' => 'class' === $universal
					? __( 'A CSS class for your own stylesheet.', 'surecart' )
					: __( 'An id for anchor links.', 'surecart' ),
			);
		}

		foreach ( (array) ( $type->attributes ?? array() ) as $name => $schema ) {
			if ( in_array( $name, self::SUPPORT_ATTRIBUTES, true ) || 0 === strpos( $name, '__' ) ) {
				continue;
			}

			$published = self::EMBEDDED_BLOCKS[ $type->name ] ?? null;

			if ( is_array( $published ) && ! in_array( $name, $published, true ) ) {
				continue;
			}

			$authored = $this->authoredName( $name );

			if ( isset( self::DEPRECATED_ATTRIBUTES[ $type->name ][ $authored ] ) ) {
				continue;
			}

			$data = array(
				'name' => $authored,
				'type' => $schema['type'] ?? 'string',
			);

			// Blocks mix snake_case and camelCase, so publish the real name beside the kebab-case one.
			if ( $name !== $authored ) {
				$data['block_attribute'] = $name;
			}

			if ( ! empty( $schema['enum'] ) ) {
				$data['enum'] = array_values( array_map( 'strval', (array) $schema['enum'] ) );
			}

			if ( isset( $schema['default'] ) && is_scalar( $schema['default'] ) ) {
				// 'true'/'false' rather than PHP's '1'/''.
				$data['default'] = is_bool( $schema['default'] )
					? ( $schema['default'] ? 'true' : 'false' )
					: (string) $schema['default'];
			}

			if ( ! empty( $schema['description'] ) ) {
				$data['description'] = (string) $schema['description'];
			}

			if ( isset( self::SEMANTIC_ENUMS[ $type->name ][ $authored ] ) ) {
				$data['enum'] = self::SEMANTIC_ENUMS[ $type->name ][ $authored ];
			}

			// Derived from the shipped icon files, so it cannot live in SEMANTIC_ENUMS.
			if ( self::BLOCK_NAMESPACE . 'icon' === $type->name && 'icon-name' === $authored ) {
				$data['enum'] = $this->icons();
			}

			$data = array_merge( $data, $this->dashboard()->values( $type->name, $authored ) );

			$attributes[ $authored ] = $data;
		}

		foreach ( (array) ( self::EXTRA_ATTRIBUTES[ $type->name ] ?? array() ) as $name => $data ) {
			$attributes[ $name ] = array_merge( array( 'name' => $name ), $data );
		}

		return $attributes;
	}
}
