<?php

namespace SureCart\Abilities\Abilities;

use SureCart\Models\Bump;

/**
 * List order bumps.
 */
class ListBumps extends AbstractAbility {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'surecart/list-bumps';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'List Order Bumps', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return __( 'List SureCart order bumps — one-click add-on offers shown on the checkout — with the price each one offers.', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_annotations(): array {
		return array(
			'readonly'    => true,
			'destructive' => false,
			'idempotent'  => true,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_instructions(): string {
		return 'Use this to see which bumps exist before creating one, so you do not offer the same add-on twice. product_ids returns the bumps whose offered price belongs to those products. archived=true returns only archived bumps instead of active ones. For one bump\'s full details, including its display conditions, use get-bump.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function check_permission(): bool {
		return current_user_can( 'read_sc_prices' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_input_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'product_ids' => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'description' => __( 'Only bumps that offer a price of these products.', 'surecart' ),
				),
				'archived'    => array(
					'type'        => 'boolean',
					'description' => __( 'true returns only archived bumps instead of active ones.', 'surecart' ),
					'default'     => false,
				),
				'page'        => array(
					'type'        => 'integer',
					'description' => __( 'Page number for pagination.', 'surecart' ),
					'default'     => 1,
				),
				'per_page'    => array(
					'type'        => 'integer',
					'description' => __( 'Number of bumps per page (max 100).', 'surecart' ),
					'default'     => 10,
				),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_output_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'success'    => array( 'type' => 'boolean' ),
				'bumps'      => array(
					'type'  => 'array',
					'items' => array( 'type' => 'object' ),
				),
				'pagination' => array(
					'type'       => 'object',
					'properties' => array(
						'count' => array( 'type' => 'integer' ),
						'page'  => array( 'type' => 'integer' ),
						'limit' => array( 'type' => 'integer' ),
					),
				),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function execute( array $input ) {
		$page     = max( 1, absint( $input['page'] ?? 1 ) );
		$per_page = max( 1, min( absint( $input['per_page'] ?? 10 ), 100 ) );
		$args     = array( 'archived' => ! empty( $input['archived'] ) );

		if ( ! empty( $input['product_ids'] ) && is_array( $input['product_ids'] ) ) {
			$args['product_ids'] = array_map( 'sanitize_text_field', $input['product_ids'] );
		}

		$bumps = Bump::where( $args )->with( array( 'price' ) )->paginate(
			array(
				'page'     => $page,
				'per_page' => $per_page,
			)
		);

		if ( is_wp_error( $bumps ) ) {
			return $bumps;
		}

		return $this->success(
			array(
				'bumps'      => array_map( array( $this, 'model_to_array' ), $bumps->data ?? array() ),
				'pagination' => array(
					'count' => $bumps->pagination->count ?? 0,
					'page'  => $page,
					'limit' => $per_page,
				),
			)
		);
	}
}
