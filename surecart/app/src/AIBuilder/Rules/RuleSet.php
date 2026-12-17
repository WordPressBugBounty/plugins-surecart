<?php

namespace SureCart\AIBuilder\Rules;

/**
 * The document rules, in the order their problems should be read.
 */
class RuleSet {
	/**
	 * The rules.
	 *
	 * @var Rule[]
	 */
	protected $rules;

	/**
	 * Constructor.
	 *
	 * @param Rule[]|null $rules Override the default set, for tests.
	 */
	public function __construct( $rules = null ) {
		$this->rules = null === $rules ? self::defaults() : $rules;
	}

	/**
	 * The shipped rules, ordered so a problem that invalidates the rest is reported first.
	 *
	 * @return Rule[]
	 */
	public static function defaults() {
		return array(
			new TemplateScopeRule(),
			new DashboardValueRule(),
			new CheckoutEssentialsRule(),
			new RequiredChildRule(),
			new PartnerElementRule(),
			new StickyPurchaseRule(),
			new PriceChoiceScopeRule(),
			new NestedLinkRule(),
			new GridClassRule(),
			new ElementClassSelectorRule(),
			new ElementTagSelectorRule(),
			new ListBudgetRule(),
			new RandomOrderPagingRule(),
			new InteractivityNamespaceRule(),
			new ClientStateBindingRule(),
			new ScriptRule(),
			new ImportRule(),
		);
	}

	/**
	 * Run every rule.
	 *
	 * @param string $document    The authored document.
	 * @param string $destination one of `ContentCompiler::destinations()`.
	 *
	 * @return Problem[]
	 */
	public function run( $document, $destination = 'page' ) {
		$problems = array();

		foreach ( $this->rules as $rule ) {
			foreach ( $rule->check( $document, $destination ) as $problem ) {
				$problems[] = $problem;
			}
		}

		return $problems;
	}
}
