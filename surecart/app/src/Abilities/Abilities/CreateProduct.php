<?php

namespace SureCart\Abilities\Abilities;

use SureCart\Models\Price;
use SureCart\Models\Product;

/**
 * Create a new product with prices.
 */
class CreateProduct extends AbstractAbility {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'surecart/create-product';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'Create Product', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return __( 'Create a new SureCart product with a name, description, and optional initial price. It starts as a draft, invisible on the storefront, unless status is published. Returns the newly created product object.', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_annotations(): array {
		return array(
			'readonly'    => false,
			'destructive' => false,
			'idempotent'  => false,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_instructions(): string {
		return 'A product name is required. An initial price can be set with price (an integer in the smallest currency unit: 1850 = $18.50), plus currency (defaults to the store currency) and recurring_interval for a subscription. Each call creates a new product — do not call multiple times for the same product. A new product is a draft: it has a page but shoppers cannot see or buy it, and the default list-products view omits it. Pass status "published" when the merchant wants it live now, or leave it draft and say so, so they know to publish it. Variants, more prices and gallery images are separate calls on the returned id: set-product-variants, create-price, set-product-gallery.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function check_permission(): bool {
		return current_user_can( 'publish_sc_products' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_input_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'name'                     => array(
					'type'        => 'string',
					'description' => __( 'Product name.', 'surecart' ),
				),
				'description'              => array(
					'type'        => 'string',
					'description' => __( 'Product description. Basic HTML (paragraphs, lists, links, bold) is kept, as in update-product.', 'surecart' ),
				),
				'price'                    => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => __( 'Optional first price, as an integer in the smallest unit of the currency: 1850 = $18.50. For a zero-decimal currency such as JPY, 1850 = ¥1850. Never send a decimal like 18.5.', 'surecart' ),
				),
				'currency'                 => array(
					'type'        => 'string',
					'description' => __( 'Three-letter ISO code of the price. Leave it out to use the store\'s currency.', 'surecart' ),
				),
				'recurring_interval'       => array(
					'type'        => 'string',
					'enum'        => array( 'day', 'week', 'month', 'year' ),
					'description' => __( 'Makes the first price a subscription billed every recurring_interval_count of these. Leave it out for a one-time price.', 'surecart' ),
				),
				'recurring_interval_count' => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => __( 'How many intervals between charges, e.g. 3 with month bills quarterly. Defaults to 1.', 'surecart' ),
				),
				'recurring'                => array(
					'type'        => 'boolean',
					'description' => __( 'Deprecated: the same as recurring_interval "month". Use recurring_interval instead.', 'surecart' ),
				),
				'status'                   => array(
					'type'        => 'string',
					'enum'        => array( 'draft', 'published' ),
					'description' => __( 'draft (the default) keeps the product off the storefront until the merchant publishes it. published makes it visible and purchasable at once.', 'surecart' ),
				),
			),
			'required'   => array( 'name' ),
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
	 */
	public function execute( array $input ) {
		$data = array(
			'name' => sanitize_text_field( $input['name'] ),
		);

		if ( ! empty( $input['description'] ) ) {
			$data['description'] = wp_kses_post( $input['description'] );
		}

		if ( ! empty( $input['status'] ) ) {
			$status = $this->product_status( $input['status'] );

			if ( is_wp_error( $status ) ) {
				return $status;
			}

			$data['status'] = $status;
		}

		$product = Product::create( $data );
		if ( is_wp_error( $product ) ) {
			return $product;
		}

		// The API drops a nested prices array on create, so the first price is its own call.
		if ( ! empty( $input['price'] ) ) {
			$price = Price::create( $this->first_price( $input, $product->id ) );

			if ( is_wp_error( $price ) ) {
				return $this->error(
					'price_not_created',
					sprintf(
						/* translators: 1: product id, 2: error message. */
						__( 'The product was created (id %1$s), but its price was not: %2$s Add it with create-price on that id; do not create the product again.', 'surecart' ),
						$product->id,
						$price->get_error_message()
					)
				);
			}

			$product = Product::with( array( 'prices' ) )->find( $product->id );
			if ( is_wp_error( $product ) ) {
				return $product;
			}
		}

		return $this->success(
			array(
				'product' => $this->model_to_array( $product ),
			)
		);
	}

	/**
	 * The first price's data, from the create-product input.
	 *
	 * @param array  $input      The input.
	 * @param string $product_id The new product.
	 *
	 * @return array
	 */
	protected function first_price( array $input, string $product_id ): array {
		$data = array(
			'product'  => $product_id,
			'amount'   => absint( $input['price'] ),
			'currency' => $this->currency( $input['currency'] ?? null ),
		);

		$interval = sanitize_key( $input['recurring_interval'] ?? ( ! empty( $input['recurring'] ) ? 'month' : '' ) );

		if ( in_array( $interval, array( 'day', 'week', 'month', 'year' ), true ) ) {
			$data['recurring_interval']       = $interval;
			$data['recurring_interval_count'] = max( 1, absint( $input['recurring_interval_count'] ?? 1 ) );
		}

		return $data;
	}
}
