<?php

namespace SureCart\Abilities\Abilities;

use SureCart\Models\Product;

/**
 * Set a product's variant options and the variants formed from them.
 */
class SetProductVariants extends AbstractAbility {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'surecart/set-product-variants';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'Set Product Variants', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return __( "Define a product's variant options (e.g. Flavor, Size) and every purchasable combination of their values, with an optional price and stock override per variant. Describes the complete set: existing options and variants are updated in place, and any not listed are removed.", 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_annotations(): array {
		return array(
			'readonly'    => false,
			'destructive' => false,
			'idempotent'  => true,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_instructions(): string {
		return 'There is no separate create-variant ability — variant options and variants are written together, in one call, onto a product that already exists (from create-product). Declare up to 3 variant_options in order, e.g. [{name: "Flavor", values: ["Chocolate Milk", "French Vanilla"]}, {name: "Size", values: ["470g", "940g"]}], then list every variant as a combination of those values: option_1 must be one of the first group\'s values, option_2 one of the second group\'s (if any), and so on — one variants entry per combination you want to sell, skipping any combination that should not be purchasable. amount overrides the product\'s price for that one variant, in the smallest currency unit (e.g. cents); omit it to let the variant use the product\'s regular prices unchanged. This call describes the complete set, so always send every option and every variant, not just what changed. It is safe to call again: an option is matched to the existing one by name and a variant by its value combination, so those are updated in place and keep their ids, and anything no longer listed is removed.';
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
				'product'         => array(
					'type'        => 'string',
					'description' => __( 'The product id to set variants on.', 'surecart' ),
				),
				'variant_options' => array(
					'type'        => 'array',
					'description' => __( 'Up to 3 option groups, in the order variants reference them via option_1/option_2/option_3.', 'surecart' ),
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'name'         => array(
								'type'        => 'string',
								'description' => __( 'Option group label shown to shoppers, e.g. "Flavor" or "Size".', 'surecart' ),
							),
							'values'       => array(
								'type'        => 'array',
								'items'       => array( 'type' => 'string' ),
								'description' => __( 'Every selectable value for this option group, e.g. ["Chocolate Milk", "French Vanilla"].', 'surecart' ),
							),
							'display_type' => array(
								'type'        => 'string',
								'enum'        => array( 'pills', 'dropdown' ),
								'default'     => 'pills',
								'description' => __( 'pills (default): a row of tap targets, and the one that can show swatch images via a gallery image tagged with an option value. dropdown: a native select, better for a long list of values.', 'surecart' ),
							),
						),
						'required'   => array( 'name', 'values' ),
					),
				),
				'variants'        => array(
					'type'        => 'array',
					'description' => __( 'One entry per purchasable combination of the variant_options values.', 'surecart' ),
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'option_1'         => array(
								'type'        => 'string',
								'description' => __( 'Value from the first variant_options group.', 'surecart' ),
							),
							'option_2'         => array(
								'type'        => 'string',
								'description' => __( 'Value from the second variant_options group, if any.', 'surecart' ),
							),
							'option_3'         => array(
								'type'        => 'string',
								'description' => __( 'Value from the third variant_options group, if any.', 'surecart' ),
							),
							'amount'           => array(
								'type'        => 'integer',
								'description' => __( "Price override for this variant, in the smallest currency unit (e.g. cents). Omit to use the product's regular prices.", 'surecart' ),
							),
							'sku'              => array(
								'type'        => 'string',
								'description' => __( 'SKU for this specific variant.', 'surecart' ),
							),
							'stock_enabled'    => array(
								'type'        => 'boolean',
								'description' => __( "Whether this variant tracks its own stock, separate from the product's.", 'surecart' ),
							),
							'stock_adjustment' => array(
								'type'        => 'integer',
								'description' => __( 'How many of this variant are in stock. Only applies when stock_enabled is true. It is the count the variant should end up with, not an amount to add, so repeating a call leaves stock as it is.', 'surecart' ),
							),
							'wp_media_id'      => array(
								'type'        => 'integer',
								'description' => __( "WordPress media library attachment id to use as this variant's thumbnail / line-item image.", 'surecart' ),
							),
						),
						'required'   => array( 'option_1' ),
					),
				),
			),
			'required'   => array( 'product', 'variant_options', 'variants' ),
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
		$id = sanitize_text_field( $input['product'] ?? '' );
		if ( empty( $id ) ) {
			return $this->error( 'missing_product', __( 'A product id is required.', 'surecart' ) );
		}

		$raw_options = $input['variant_options'] ?? array();
		if ( empty( $raw_options ) || ! is_array( $raw_options ) ) {
			return $this->error( 'missing_variant_options', __( 'At least one variant option is required.', 'surecart' ) );
		}
		if ( count( $raw_options ) > 3 ) {
			return $this->error( 'too_many_variant_options', __( 'A product supports at most 3 variant options.', 'surecart' ) );
		}

		$variant_options = array();
		foreach ( array_values( $raw_options ) as $position => $option ) {
			$name   = sanitize_text_field( $option['name'] ?? '' );
			$values = array_values( array_filter( array_map( 'sanitize_text_field', (array) ( $option['values'] ?? array() ) ) ) );

			if ( '' === $name || empty( $values ) ) {
				return $this->error( 'invalid_variant_option', __( 'Each variant option needs a name and at least one value.', 'surecart' ) );
			}

			$display_type = sanitize_text_field( $option['display_type'] ?? 'pills' );
			if ( ! in_array( $display_type, array( 'pills', 'dropdown' ), true ) ) {
				$display_type = 'pills';
			}

			$variant_options[] = array(
				'name'         => $name,
				'values'       => $values,
				// The platform calls pills "radio" and rejects "pills".
				'display_type' => 'pills' === $display_type ? 'radio' : $display_type,
				'position'     => $position,
			);
		}

		$raw_variants = $input['variants'] ?? array();
		if ( empty( $raw_variants ) || ! is_array( $raw_variants ) ) {
			return $this->error( 'missing_variants', __( 'At least one variant is required.', 'surecart' ) );
		}

		// The picker only offers declared values, so an undeclared one would make a variant nobody can buy.
		$allowed_values = array_column( $variant_options, 'values' );

		$variants = array();
		$seen     = array();
		foreach ( array_values( $raw_variants ) as $position => $variant ) {
			$entry = array( 'position' => $position );

			foreach ( array( 1, 2, 3 ) as $n ) {
				$key = "option_$n";
				if ( empty( $variant[ $key ] ) ) {
					continue;
				}

				if ( ! isset( $allowed_values[ $n - 1 ] ) ) {
					return $this->error(
						'unknown_variant_option',
						sprintf(
							/* translators: %s: option key, e.g. option_2 */
							__( '%s was set on a variant, but there is no variant option in that position.', 'surecart' ),
							$key
						)
					);
				}

				$value = sanitize_text_field( $variant[ $key ] );

				if ( ! in_array( $value, $allowed_values[ $n - 1 ], true ) ) {
					return $this->error(
						'unknown_variant_value',
						sprintf(
							/* translators: 1: the value that was sent, 2: the option key, 3: comma-separated allowed values */
							__( '"%1$s" is not a declared value for %2$s. Allowed values: %3$s.', 'surecart' ),
							$value,
							$key,
							implode( ', ', $allowed_values[ $n - 1 ] )
						)
					);
				}

				$entry[ $key ] = $value;
			}

			if ( empty( $entry['option_1'] ) ) {
				return $this->error( 'missing_option_1', __( 'Every variant needs at least option_1.', 'surecart' ) );
			}

			// Two entries for one combination would both map onto the same existing variant id.
			$combination = $this->combination( $entry['option_1'], $entry['option_2'] ?? '', $entry['option_3'] ?? '' );

			if ( isset( $seen[ $combination ] ) ) {
				return $this->error(
					'duplicate_variant',
					sprintf(
						/* translators: %s: the repeated value combination, e.g. "Chocolate / 470g". */
						__( 'The combination "%s" is listed more than once. Send each combination of values once.', 'surecart' ),
						implode( ' / ', array_filter( array( $entry['option_1'], $entry['option_2'] ?? '', $entry['option_3'] ?? '' ) ) )
					)
				);
			}

			$seen[ $combination ] = true;

			if ( isset( $variant['amount'] ) ) {
				$amount = intval( $variant['amount'] );
				if ( $amount < 0 ) {
					return $this->error( 'invalid_amount', __( 'A variant amount must be zero or greater.', 'surecart' ) );
				}
				$entry['amount'] = $amount;
			}

			if ( ! empty( $variant['sku'] ) ) {
				$entry['sku'] = sanitize_text_field( $variant['sku'] );
			}

			if ( isset( $variant['stock_enabled'] ) ) {
				$entry['stock_enabled'] = (bool) $variant['stock_enabled'];
			}

			// The platform takes stock as an adjustment to what is there. The input is the count
			// wanted, turned into that difference once the existing variant is known.
			if ( isset( $variant['stock_adjustment'] ) ) {
				$stock = intval( $variant['stock_adjustment'] );

				if ( $stock < 0 ) {
					return $this->error( 'invalid_stock', __( 'A variant stock count must be zero or greater.', 'surecart' ) );
				}

				$entry['stock'] = $stock;
			}

			if ( ! empty( $variant['wp_media_id'] ) ) {
				$entry['metadata'] = array( 'wp_media' => absint( $variant['wp_media_id'] ) );
			}

			$variants[] = $entry;
		}

		// Carry existing ids and mark removed variants deleted, as the admin's save does, so a rerun updates in place.
		$existing = Product::with( array( 'variants', 'variant_options' ) )->find( $id );

		if ( is_wp_error( $existing ) ) {
			return $existing;
		}

		$variant_options = $this->reuse_option_ids( $variant_options, $this->relation( $existing->variant_options ?? null ) );
		$variants        = $this->reconcile_variants( $variants, $this->relation( $existing->variants ?? null ) );

		$product = Product::update(
			array(
				'id'              => $id,
				'variant_options' => $variant_options,
				'variants'        => $variants,
			)
		);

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
	 * A relation as a plain list, whether the API returned it flat or as `{ data: [...] }`.
	 *
	 * @param mixed $relation The relation value on the product.
	 * @return array
	 */
	protected function relation( $relation ): array {
		if ( is_object( $relation ) && isset( $relation->data ) ) {
			$relation = $relation->data;
		}

		return is_array( $relation ) ? array_values( $relation ) : array();
	}

	/**
	 * Carry each existing option's id onto the incoming option with the same name.
	 *
	 * @param array $options  The options as authored.
	 * @param array $existing The product's current options.
	 * @return array
	 */
	protected function reuse_option_ids( array $options, array $existing ): array {
		$ids = array();

		foreach ( $existing as $option ) {
			$name = strtolower( trim( (string) ( $option->name ?? '' ) ) );

			if ( '' !== $name && ! empty( $option->id ) ) {
				$ids[ $name ] = $option->id;
			}
		}

		foreach ( $options as &$option ) {
			$name = strtolower( $option['name'] );

			if ( isset( $ids[ $name ] ) ) {
				$option['id'] = $ids[ $name ];
			}
		}

		unset( $option );

		return $options;
	}

	/**
	 * Carry existing ids onto matching value combinations, and mark the rest deleted.
	 *
	 * @param array $variants The variants as authored.
	 * @param array $existing The product's current variants.
	 * @return array
	 */
	protected function reconcile_variants( array $variants, array $existing ): array {
		$ids   = array();
		$stock = array();

		foreach ( $existing as $variant ) {
			if ( ! empty( $variant->id ) ) {
				$key           = $this->combination( $variant->option_1 ?? '', $variant->option_2 ?? '', $variant->option_3 ?? '' );
				$ids[ $key ]   = $variant->id;
				$stock[ $key ] = (int) ( $variant->available_stock ?? 0 );
			}
		}

		$kept = array();

		foreach ( $variants as &$variant ) {
			$key = $this->combination( $variant['option_1'] ?? '', $variant['option_2'] ?? '', $variant['option_3'] ?? '' );

			if ( isset( $ids[ $key ] ) ) {
				$variant['id'] = $ids[ $key ];
				$kept[ $key ]  = true;
			}

			if ( isset( $variant['stock'] ) ) {
				$adjustment = $variant['stock'] - ( $stock[ $key ] ?? 0 );

				if ( 0 !== $adjustment ) {
					$variant['stock_adjustment'] = $adjustment;
				}

				unset( $variant['stock'] );
			}
		}

		unset( $variant );

		foreach ( $ids as $key => $variant_id ) {
			if ( ! isset( $kept[ $key ] ) ) {
				$variants[] = array(
					'id'     => $variant_id,
					'status' => 'deleted',
				);
			}
		}

		return $variants;
	}

	/**
	 * A case-insensitive key for a variant's value combination.
	 *
	 * @param string $option_1 First option value.
	 * @param string $option_2 Second option value.
	 * @param string $option_3 Third option value.
	 * @return string
	 */
	protected function combination( $option_1, $option_2, $option_3 ): string {
		return strtolower( trim( (string) $option_1 ) . '|' . trim( (string) $option_2 ) . '|' . trim( (string) $option_3 ) );
	}
}
