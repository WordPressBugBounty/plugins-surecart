<?php

namespace SureCart\Integrations\WPML;

/**
 * Translates line item product names in SureCart checkout and line item REST responses.
 */
class CartLineItemTranslator {
	/**
	 * Only these fields are rendered for line items.
	 *
	 * @var string[]
	 */
	const FIELDS = array( 'name', 'description', 'slug' );

	/**
	 * Translated product source.
	 *
	 * @var ProductTranslationSource
	 */
	protected $source;

	/**
	 * Constructor.
	 *
	 * @param ProductTranslationSource $source Translated product source.
	 */
	public function __construct( ProductTranslationSource $source ) {
		$this->source = $source;
	}

	/**
	 * Bootstrap the filter.
	 *
	 * @return void
	 */
	public function bootstrap() {
		// Late priority: run after currency conversion and other response processors.
		add_filter( 'rest_post_dispatch', array( $this, 'translateCheckoutResponse' ), 20, 3 );
	}

	/**
	 * Translate line items on `/surecart/v1/checkouts` and `/surecart/v1/line_items` responses.
	 *
	 * @param \WP_REST_Response $response Response.
	 * @param \WP_REST_Server   $server   Server.
	 * @param \WP_REST_Request  $request  Request.
	 * @return \WP_REST_Response
	 */
	public function translateCheckoutResponse( $response, $server, $request ) {
		if ( ! $response instanceof \WP_REST_Response || ! $request instanceof \WP_REST_Request ) {
			return $response;
		}

		$route = (string) $request->get_route();
		if ( false !== strpos( $route, '/surecart/v1/checkouts' ) ) {
			$translate = array( $this, 'translateCheckout' );
		} elseif ( false !== strpos( $route, '/surecart/v1/line_items' ) ) {
			// The cart stores the checkout embedded in add/update line item responses.
			$translate = array( $this, 'translateLineItem' );
		} else {
			return $response;
		}

		$data = $response->get_data();
		if ( ! is_array( $data ) ) {
			return $response;
		}

		// Index responses wrap items in `data`; single responses are the item itself.
		if ( isset( $data['data'] ) && is_array( $data['data'] ) && ! isset( $data['line_items'] ) ) {
			$data['data'] = array_map( $translate, $data['data'] );
		} else {
			$data = call_user_func( $translate, $data );
		}

		$response->set_data( $data );
		return $response;
	}

	/**
	 * Translate every line item's product fields on one checkout.
	 *
	 * @param mixed $checkout Checkout payload.
	 * @return mixed
	 */
	public function translateCheckout( $checkout ) {
		if ( ! is_array( $checkout ) || empty( $checkout['line_items']['data'] ) || ! is_array( $checkout['line_items']['data'] ) ) {
			return $checkout;
		}

		foreach ( $checkout['line_items']['data'] as $i => $line_item ) {
			$checkout['line_items']['data'][ $i ] = $this->translateProduct( $line_item );
		}

		return $checkout;
	}

	/**
	 * Translate a line item's product fields and its expanded checkout.
	 *
	 * @param mixed $line_item Line item payload.
	 * @return mixed
	 */
	public function translateLineItem( $line_item ) {
		if ( ! is_array( $line_item ) ) {
			return $line_item;
		}

		$line_item = $this->translateProduct( $line_item );

		if ( isset( $line_item['checkout'] ) && is_array( $line_item['checkout'] ) ) {
			$line_item['checkout'] = $this->translateCheckout( $line_item['checkout'] );
		}

		return $line_item;
	}

	/**
	 * Merge the translated product fields into one line item's expanded product.
	 *
	 * @param mixed $line_item Line item payload.
	 * @return mixed
	 */
	protected function translateProduct( $line_item ) {
		if ( ! is_array( $line_item ) || ! isset( $line_item['price']['product'] ) || ! is_array( $line_item['price']['product'] ) ) {
			return $line_item;
		}

		$fields = $this->source->getFields( $line_item['price']['product']['id'] ?? null );
		if ( ! $fields ) {
			return $line_item;
		}

		$line_item['price']['product'] = array_merge(
			$line_item['price']['product'],
			array_intersect_key( $fields, array_flip( self::FIELDS ) )
		);

		return $line_item;
	}
}
