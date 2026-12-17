<?php

namespace SureCart\Abilities\Abilities;

use SureCart\Models\Product;

/**
 * Update an existing product.
 */
class UpdateProduct extends AbstractAbility {

	/**
	 * Boolean product toggles accepted from input.
	 *
	 * @var string[]
	 */
	const BOOLEAN_FIELDS = array(
		'archived',
		'featured',
		'stock_enabled',
		'tax_enabled',
		'shipping_enabled',
		'reviews_enabled',
		'solicit_reviews',
		'licensing_enabled',
		'auto_fulfill_enabled',
		'allow_out_of_stock_purchases',
	);

	/**
	 * Enum fields and their allowed values.
	 *
	 * @var array<string, string[]>
	 */
	const ENUM_FIELDS = array(
		'status'       => array( 'draft', 'published' ),
		'tax_category' => array( 'digital', 'tangible' ),
		'weight_unit'  => array( 'lb', 'oz', 'kg', 'g' ),
	);

	/**
	 * Nullable integer limits — explicit null clears the limit.
	 *
	 * @var string[]
	 */
	const NULLABLE_INT_FIELDS = array(
		'purchase_limit',
		'license_activation_limit',
	);

	/**
	 * Allowed dimension units.
	 *
	 * @var string[]
	 */
	const DIMENSION_UNITS = array( 'cm', 'mm', 'm', 'in', 'ft' );

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'surecart/update-product';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'Update Product', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return __( 'Update an existing SureCart product by its ID. Supports changing the name, slug, description, status, archived (restore), SKU, featured, stock, tax, shipping, reviews, licensing, weight/dimensions, limits, affiliate commission and metadata. Only provided fields are updated; omitted fields remain unchanged.', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_annotations(): array {
		return array(
			'readonly'    => false,
			'destructive' => false,
			// stock_adjustment is relative, so a retried call adjusts stock twice.
			'idempotent'  => false,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_instructions(): string {
		return 'Requires a valid product ID. Only include the fields you want to change — omitted fields are not modified. stock_adjustment is relative: to reach a target stock, subtract the current stock from the target and send the difference (enable stock_enabled if tracking is off). Set purchase_limit or license_activation_limit to null to remove the limit. Changing the slug changes the product URL. To archive a product, use archive-product instead. create-product leaves a new product in draft status, invisible on the storefront and excluded from list-products\' default filter — pass status: "published" here once its prices, variants and content are ready.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function check_permission(): bool {
		return current_user_can( 'edit_sc_products' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_input_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'id'                           => array(
					'type'        => 'string',
					'description' => __( 'The product ID to update.', 'surecart' ),
				),
				'name'                         => array(
					'type'        => 'string',
					'description' => __( 'New product name.', 'surecart' ),
				),
				'description'                  => array(
					'type'        => 'string',
					'description' => __( 'New product description. Basic HTML (paragraphs, lists, links, bold) is kept. An empty string clears it.', 'surecart' ),
				),
				'archived'                     => array(
					'type'        => 'boolean',
					'description' => __( 'false restores a product archived with archive-product; true archives it.', 'surecart' ),
				),
				'metadata'                     => array(
					'type'                 => 'object',
					'description'          => __( 'String key-value metadata. Keys sent are set; keys left out are kept. Use set-product-gallery for images, not gallery_ids here.', 'surecart' ),
					'additionalProperties' => array( 'type' => 'string' ),
				),
				'status'                       => array(
					'type'        => 'string',
					'enum'        => self::ENUM_FIELDS['status'],
					'description' => __( 'Publication status. A new product from create-product starts as draft — set this to published to make it visible on the storefront and in the default list-products/list-orders views.', 'surecart' ),
				),
				'slug'                         => array(
					'type'        => 'string',
					'description' => __( 'The URL slug. Changing it changes the product URL, so any existing link to the old one stops working — only send it when the merchant has asked, or for a product that was never public.', 'surecart' ),
				),
				'sku'                          => array(
					'type'        => 'string',
					'description' => __( 'Stock keeping unit. SureCart does not stop two products sharing one, so check list-products first. An empty string clears it.', 'surecart' ),
				),
				'featured'                     => array(
					'type'        => 'boolean',
					'description' => __( 'Whether the product is featured, which product lists set to featured show.', 'surecart' ),
				),
				'stock_enabled'                => array(
					'type'        => 'boolean',
					'description' => __( 'Whether stock tracking is enabled for the product.', 'surecart' ),
				),
				'stock_adjustment'             => array(
					'type'        => 'integer',
					'description' => __( 'Amount to adjust the current stock by (positive to add, negative to subtract). This is a relative adjustment, not an absolute quantity.', 'surecart' ),
				),
				'allow_out_of_stock_purchases' => array(
					'type'        => 'boolean',
					'description' => __( 'Whether purchases are allowed when stock runs out.', 'surecart' ),
				),
				'tax_enabled'                  => array(
					'type'        => 'boolean',
					'description' => __( 'Whether the product is taxable.', 'surecart' ),
				),
				'tax_category'                 => array(
					'type'        => 'string',
					'enum'        => self::ENUM_FIELDS['tax_category'],
					'description' => __( 'The tax category for the product.', 'surecart' ),
				),
				'shipping_enabled'             => array(
					'type'        => 'boolean',
					'description' => __( 'Whether checkouts with this product require a full shipping address.', 'surecart' ),
				),
				'auto_fulfill_enabled'         => array(
					'type'        => 'boolean',
					'description' => __( 'Whether the product is auto-fulfilled when purchased. Only allowed when shipping is disabled.', 'surecart' ),
				),
				'weight'                       => array(
					'type'        => 'number',
					'minimum'     => 0,
					'description' => __( 'The product weight.', 'surecart' ),
				),
				'weight_unit'                  => array(
					'type'        => 'string',
					'enum'        => self::ENUM_FIELDS['weight_unit'],
					'description' => __( 'The weight unit for the product.', 'surecart' ),
				),
				'dimensions'                   => array(
					'type'        => 'object',
					'description' => __( 'The physical dimensions for shipping calculations. Send all three sides and the unit; to change one side, read the current values first.', 'surecart' ),
					'required'    => array( 'length', 'width', 'height', 'unit' ),
					'properties'  => array(
						'length' => array(
							'type'    => 'number',
							'minimum' => 0,
						),
						'width'  => array(
							'type'    => 'number',
							'minimum' => 0,
						),
						'height' => array(
							'type'    => 'number',
							'minimum' => 0,
						),
						'unit'   => array(
							'type' => 'string',
							'enum' => self::DIMENSION_UNITS,
						),
					),
				),
				'purchase_limit'               => array(
					'type'        => array( 'integer', 'null' ),
					'minimum'     => 0,
					'description' => __( 'Max number of times a customer can purchase the product. Null removes the limit.', 'surecart' ),
				),
				'reviews_enabled'              => array(
					'type'        => 'boolean',
					'description' => __( 'Whether reviews are enabled for the product.', 'surecart' ),
				),
				'solicit_reviews'              => array(
					'type'        => 'boolean',
					'description' => __( 'Whether to solicit reviews with automatic emails to customers.', 'surecart' ),
				),
				'licensing_enabled'            => array(
					'type'        => 'boolean',
					'description' => __( 'Whether licensing is enabled for the product.', 'surecart' ),
				),
				'license_activation_limit'     => array(
					'type'        => array( 'integer', 'null' ),
					'minimum'     => 0,
					'description' => __( 'Max activations allowed per license. Null allows unlimited activations.', 'surecart' ),
				),
				'commission_structure'         => array(
					'type'        => 'object',
					'description' => __( 'The affiliate commission structure for this product. Use percent_commission OR amount_commission, not both.', 'surecart' ),
					'properties'  => array(
						'percent_commission'              => array(
							'type'        => array( 'number', 'null' ),
							'minimum'     => 0,
							'maximum'     => 100,
							'description' => __( 'Percentage of the checkout total paid to affiliates (0-100).', 'surecart' ),
						),
						'amount_commission'               => array(
							'type'        => array( 'integer', 'null' ),
							'minimum'     => 0,
							'description' => __( 'Flat commission amount in cents.', 'surecart' ),
						),
						'recurring_commissions_enabled'   => array(
							'type'        => 'boolean',
							'description' => __( 'Whether to award commissions on subscription renewals.', 'surecart' ),
						),
						'recurring_commission_days'       => array(
							'type'        => array( 'integer', 'null' ),
							'minimum'     => 0,
							'description' => __( 'How many days to award subscription commissions. Null means forever.', 'surecart' ),
						),
						'repeat_customer_commissions_enabled' => array(
							'type'        => 'boolean',
							'description' => __( 'Whether to award commissions on future purchases by the same customer.', 'surecart' ),
						),
						'repeat_customer_commission_days' => array(
							'type'        => array( 'integer', 'null' ),
							'minimum'     => 0,
							'description' => __( 'How many days to award repeat customer commissions. Null means forever.', 'surecart' ),
						),
					),
				),
			),
			'required'   => array( 'id' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_output_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'success' => array( 'type' => 'boolean' ),
				'product' => array( 'type' => 'object' ),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $input The input data.
	 */
	public function execute( array $input ) {
		$id = sanitize_text_field( $input['id'] ?? '' );
		if ( empty( $id ) ) {
			return $this->error( 'missing_id', __( 'A product ID is required.', 'surecart' ) );
		}

		$data = $this->sanitize_fields( $input );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( empty( $data ) ) {
			// A zero stock_adjustment is dropped as a no-op, so say so instead of claiming nothing was sent.
			if ( isset( $input['stock_adjustment'] ) ) {
				return $this->error( 'invalid_stock_adjustment', __( 'A stock_adjustment of 0 changes nothing. Send a non-zero value or another field to update.', 'surecart' ) );
			}
			return $this->error( 'missing_fields', __( 'At least one field must be provided to update.', 'surecart' ) );
		}

		$data['id'] = $id;
		$product    = Product::update( $data );
		if ( is_wp_error( $product ) ) {
			return $product;
		}

		return $this->success(
			array(
				'product' => $this->model_to_array( $product ),
			)
		);
	}

	/**
	 * Build the sanitized update payload from raw input.
	 *
	 * WP_Ability::execute() validates input_schema (types, enums, minimums,
	 * required dimension sides) before this runs, including bulk items, so
	 * those rules live in the schema only.
	 *
	 * @param array $input The raw ability input.
	 *
	 * @return array|\WP_Error Sanitized fields, or WP_Error on invalid values.
	 */
	protected function sanitize_fields( array $input ) {
		$data = array();

		// isset, not empty: falsy strings like "0" are real values.
		if ( isset( $input['name'] ) && '' !== $input['name'] ) {
			$data['name'] = sanitize_text_field( $input['name'] );
		}

		if ( isset( $input['description'] ) ) {
			$data['description'] = wp_kses_post( $input['description'] );
		}

		if ( ! empty( $input['metadata'] ) && is_array( $input['metadata'] ) ) {
			$sanitized_meta = array();
			foreach ( $input['metadata'] as $key => $value ) {
				if ( ! is_string( $value ) && ! is_numeric( $value ) ) {
					return $this->error( 'invalid_metadata', __( 'Metadata values must be strings.', 'surecart' ) );
				}
				$sanitized_meta[ sanitize_text_field( $key ) ] = sanitize_text_field( (string) $value );
			}
			$data['metadata'] = $sanitized_meta;
		}

		if ( isset( $input['slug'] ) && '' !== $input['slug'] ) {
			$slug = sanitize_title( $input['slug'] );
			if ( '' === $slug ) {
				return $this->error( 'invalid_slug', __( 'slug must contain at least one letter or number.', 'surecart' ) );
			}
			$data['slug'] = $slug;
		}

		// isset, not empty: "0" is a valid SKU and an empty string clears it.
		if ( isset( $input['sku'] ) ) {
			$data['sku'] = sanitize_text_field( (string) $input['sku'] );
		}

		foreach ( self::ENUM_FIELDS as $field => $allowed ) {
			// Validate "0" rather than skipping it as falsy.
			if ( ! isset( $input[ $field ] ) || '' === $input[ $field ] ) {
				continue;
			}
			$value = sanitize_text_field( $input[ $field ] );
			if ( ! in_array( $value, $allowed, true ) ) {
				/* translators: 1: field name, 2: comma-separated list of allowed values */
				return $this->error( 'invalid_' . $field, sprintf( __( '%1$s must be one of: %2$s', 'surecart' ), $field, implode( ', ', $allowed ) ) );
			}
			$data[ $field ] = $value;
		}

		foreach ( self::BOOLEAN_FIELDS as $field ) {
			if ( isset( $input[ $field ] ) ) {
				$data[ $field ] = rest_sanitize_boolean( $input[ $field ] );
			}
		}

		// Explicit null clears the limit, so distinguish "absent" from "null".
		// Anything else non-numeric is an error — never silently clear a limit.
		foreach ( self::NULLABLE_INT_FIELDS as $field ) {
			if ( ! array_key_exists( $field, $input ) ) {
				continue;
			}
			if ( null !== $input[ $field ] && ! is_numeric( $input[ $field ] ) ) {
				/* translators: %s: field name */
				return $this->error( 'invalid_' . $field, sprintf( __( '%s must be an integer or null.', 'surecart' ), $field ) );
			}
			$data[ $field ] = null === $input[ $field ] ? null : (int) $input[ $field ];
		}

		if ( isset( $input['weight'] ) ) {
			if ( ! is_numeric( $input['weight'] ) ) {
				return $this->error( 'invalid_weight', __( 'weight must be a number.', 'surecart' ) );
			}
			$data['weight'] = (float) $input['weight'];
		}

		if ( isset( $input['stock_adjustment'] ) ) {
			if ( ! is_numeric( $input['stock_adjustment'] ) ) {
				return $this->error( 'invalid_stock_adjustment', __( 'stock_adjustment must be an integer.', 'surecart' ) );
			}
			// Zero is a no-op adjustment, so only send a real delta.
			if ( 0 !== (int) $input['stock_adjustment'] ) {
				$data['stock_adjustment'] = (int) $input['stock_adjustment'];
			}
		}

		if ( ! empty( $input['dimensions'] ) ) {
			if ( ! is_array( $input['dimensions'] ) ) {
				return $this->error( 'invalid_dimensions', __( 'dimensions must be an object.', 'surecart' ) );
			}
			$dimensions = array();
			foreach ( array( 'length', 'width', 'height' ) as $side ) {
				if ( ! isset( $input['dimensions'][ $side ] ) ) {
					continue;
				}
				if ( ! is_numeric( $input['dimensions'][ $side ] ) ) {
					/* translators: %s: dimension side (length, width, height) */
					return $this->error( 'invalid_dimensions', sprintf( __( 'Dimensions %s must be a number.', 'surecart' ), $side ) );
				}
				$dimensions[ $side ] = (float) $input['dimensions'][ $side ];
			}
			if ( ! empty( $input['dimensions']['unit'] ) ) {
				$unit = sanitize_text_field( $input['dimensions']['unit'] );
				if ( ! in_array( $unit, self::DIMENSION_UNITS, true ) ) {
					/* translators: %s: comma-separated list of allowed units */
					return $this->error( 'invalid_dimensions', sprintf( __( 'Dimensions unit must be one of: %s', 'surecart' ), implode( ', ', self::DIMENSION_UNITS ) ) );
				}
				$dimensions['unit'] = $unit;
			}
			if ( ! empty( $dimensions ) ) {
				$data['dimensions'] = $dimensions;
			}
		}

		if ( ! empty( $input['commission_structure'] ) ) {
			if ( ! is_array( $input['commission_structure'] ) ) {
				return $this->error( 'invalid_commission_structure', __( 'commission_structure must be an object.', 'surecart' ) );
			}
			$commission = $this->sanitize_commission_structure( $input['commission_structure'] );
			if ( is_wp_error( $commission ) ) {
				return $commission;
			}
			$data['commission_structure'] = $commission;
		}

		return $data;
	}

	/**
	 * Sanitize the commission structure payload.
	 *
	 * The commission type is derived from whichever of percent/amount is set,
	 * so setting one explicitly nulls the other — otherwise a leftover
	 * amount_commission would silently keep the product on a flat rate.
	 *
	 * @param array $input The raw commission structure input.
	 *
	 * @return array|\WP_Error Sanitized structure, or WP_Error on invalid values.
	 */
	protected function sanitize_commission_structure( array $input ) {
		$commission = array();

		// Percent may be fractional; amounts (cents) and day counts are integers.
		if ( array_key_exists( 'percent_commission', $input ) ) {
			if ( null !== $input['percent_commission'] && ! is_numeric( $input['percent_commission'] ) ) {
				return $this->error( 'invalid_commission_structure', __( 'percent_commission must be a number or null.', 'surecart' ) );
			}
			$percent = null === $input['percent_commission'] ? null : (float) $input['percent_commission'];
			if ( null !== $percent && ( $percent < 0 || $percent > 100 ) ) {
				return $this->error( 'invalid_commission_structure', __( 'percent_commission must be between 0 and 100.', 'surecart' ) );
			}
			$commission['percent_commission'] = $percent;
		}

		foreach ( array( 'amount_commission', 'recurring_commission_days', 'repeat_customer_commission_days' ) as $field ) {
			if ( ! array_key_exists( $field, $input ) ) {
				continue;
			}
			if ( null !== $input[ $field ] && ! is_numeric( $input[ $field ] ) ) {
				/* translators: %s: field name */
				return $this->error( 'invalid_commission_structure', sprintf( __( '%s must be an integer or null.', 'surecart' ), $field ) );
			}
			$commission[ $field ] = null === $input[ $field ] ? null : (int) $input[ $field ];
		}

		// The commission type is derived from whichever of percent/amount is
		// set, so both non-null at once is ambiguous — reject it.
		if ( isset( $commission['percent_commission'], $commission['amount_commission'] ) ) {
			return $this->error( 'invalid_commission_structure', __( 'Provide percent_commission or amount_commission, not both.', 'surecart' ) );
		}

		// Providing one of percent/amount nulls the other — even an explicit
		// zero — so a leftover value cannot keep the old commission type.
		if ( array_key_exists( 'percent_commission', $input ) && ! array_key_exists( 'amount_commission', $input ) ) {
			$commission['amount_commission'] = null;
		}
		if ( array_key_exists( 'amount_commission', $input ) && ! array_key_exists( 'percent_commission', $input ) ) {
			$commission['percent_commission'] = null;
		}

		foreach ( array( 'recurring_commissions_enabled', 'repeat_customer_commissions_enabled' ) as $field ) {
			if ( isset( $input[ $field ] ) ) {
				$commission[ $field ] = rest_sanitize_boolean( $input[ $field ] );
			}
		}

		return $commission;
	}
}
