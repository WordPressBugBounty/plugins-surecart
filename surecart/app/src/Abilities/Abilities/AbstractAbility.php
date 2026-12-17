<?php

namespace SureCart\Abilities\Abilities;

/**
 * Base class for all SureCart abilities.
 */
abstract class AbstractAbility {

	/**
	 * Get the ability name (e.g., 'surecart/list-products').
	 *
	 * @return string
	 */
	abstract public function get_name(): string;

	/**
	 * Get the ability label.
	 *
	 * @return string
	 */
	abstract public function get_label(): string;

	/**
	 * Get the ability description.
	 *
	 * @return string
	 */
	abstract public function get_description(): string;

	/**
	 * Get the ability annotations.
	 *
	 * @return array{readonly: bool, destructive: bool, idempotent: bool}
	 */
	abstract public function get_annotations(): array;

	/**
	 * Get AI-facing instructions for when and how to use this ability.
	 *
	 * @return string
	 */
	public function get_instructions(): string {
		return '';
	}

	/**
	 * Get the JSON Schema for the input.
	 *
	 * @return array
	 */
	abstract public function get_input_schema(): array;

	/**
	 * Get the JSON Schema for the output.
	 *
	 * @return array
	 */
	abstract public function get_output_schema(): array;

	/**
	 * Execute the ability.
	 *
	 * @param array $input The input data.
	 *
	 * @return array|\WP_Error The result array on success, or WP_Error on failure.
	 */
	abstract public function execute( array $input );

	/**
	 * Check if the current user has permission to execute this ability.
	 *
	 * @return bool
	 */
	public function check_permission(): bool {
		return false;
	}

	/**
	 * Get the full configuration array for wp_register_ability().
	 *
	 * @return array
	 */
	public function get_config(): array {
		return array(
			'label'               => $this->get_label(),
			'description'         => $this->get_description(),
			'category'            => 'surecart-ecommerce',
			'permission_callback' => array( $this, 'check_permission' ),
			'input_schema'        => $this->get_input_schema(),
			'output_schema'       => $this->get_output_schema(),
			'execute_callback'    => function ( array $input ) {
				$rejected = $this->reject_unknown_parameters( $input );

				if ( is_wp_error( $rejected ) ) {
					return $rejected;
				}

				$result = $this->execute( $input );
				return is_wp_error( $result ) ? $this->extract_detailed_error( $result ) : $result;
			},
			'meta'                => array(
				'public'       => true, // Unified exposure flag (WP 7.1+).
				'show_in_rest' => true,
				'annotations'  => $this->get_annotations(),
				'instructions' => $this->get_instructions(),
				'mcp'          => array(
					'public' => true,
				),
			),
		);
	}

	/**
	 * Fail on a parameter this ability does not declare, instead of ignoring it.
	 *
	 * @param array $input The raw input.
	 * @return true|\WP_Error
	 */
	protected function reject_unknown_parameters( array $input ) {
		$schema = $this->get_input_schema();

		// No declared properties means freeform input.
		if ( empty( $schema['properties'] ) || ! is_array( $schema['properties'] ) ) {
			return true;
		}

		$unknown = array_diff( array_keys( $input ), array_keys( $schema['properties'] ) );

		// Keys REST and MCP transports add on their own are not the caller's mistake.
		$unknown = array_filter(
			$unknown,
			function ( $key ) {
				return 0 !== strpos( (string) $key, '_' )
					&& ! in_array( $key, array( 'context', 'locale', 'fields', 'namespace' ), true );
			}
		);

		if ( empty( $unknown ) ) {
			return true;
		}

		return $this->error(
			'unknown_parameter',
			sprintf(
				/* translators: 1: comma-separated unknown parameter names, 2: comma-separated accepted parameter names. */
				__( 'This ability does not accept %1$s, and ignoring it would have returned results that look right and are not. It accepts: %2$s. Re-read the input schema and call again with the correct name.', 'surecart' ),
				implode( ', ', $unknown ),
				implode( ', ', array_keys( $schema['properties'] ) )
			)
		);
	}

	/**
	 * Return a success response.
	 *
	 * @param array $data The response data.
	 *
	 * @return array
	 */
	protected function success( array $data = array() ): array {
		return array_merge( array( 'success' => true ), $data );
	}

	/**
	 * Return a WP_Error for a validation or logic error.
	 *
	 * @param string $code    The error code.
	 * @param string $message The error message.
	 *
	 * @return \WP_Error
	 */
	protected function error( string $code, string $message ): \WP_Error {
		// A caller's mistake; without a status the REST layer answers 500, which reads as a server fault.
		return new \WP_Error( $code, $message, array( 'status' => 400 ) );
	}

	/**
	 * A product status as sent, or the error create and update both give for anything else.
	 *
	 * @param mixed $status The status as sent.
	 *
	 * @return string|\WP_Error
	 */
	protected function product_status( $status ) {
		$status = sanitize_text_field( (string) $status );

		if ( ! in_array( $status, array( 'draft', 'published' ), true ) ) {
			return $this->error( 'invalid_status', __( 'status must be draft or published.', 'surecart' ) );
		}

		return $status;
	}

	/**
	 * The currency a price or coupon gets when none is given: the store's, never a guess.
	 *
	 * @param mixed $currency The currency as sent, if any.
	 *
	 * @return string Lowercase ISO code.
	 */
	protected function currency( $currency = null ): string {
		$currency = is_string( $currency ) ? sanitize_text_field( $currency ) : '';

		if ( '' === $currency ) {
			$currency = (string) ( \SureCart::account()->currency ?? '' );
		}

		return strtolower( '' === $currency ? 'usd' : $currency );
	}

	/**
	 * A scratch ("was") amount, which must exceed the amount it is struck through beside.
	 *
	 * @param mixed    $scratch The scratch amount as sent.
	 * @param int|null $against The amount charged, or null when it is not known.
	 *
	 * @return int|null|\WP_Error Null for 0, which is how the API clears a scratch amount.
	 */
	protected function scratch_amount( $scratch, ?int $against ) {
		$scratch = intval( $scratch );

		if ( $scratch < 0 ) {
			return $this->error( 'invalid_scratch_amount', __( 'scratch_amount must be zero or greater. Use 0 to take the price off sale.', 'surecart' ) );
		}

		// The API validates 0 as a compare-at price below the amount and rejects it.
		if ( 0 === $scratch ) {
			return null;
		}

		if ( $scratch > 0 && null !== $against && $scratch <= $against ) {
			return $this->error(
				'invalid_scratch_amount',
				sprintf(
					/* translators: 1: the scratch amount given, 2: the price's amount in cents. */
					__( 'scratch_amount (%1$d) has to be greater than the price\'s amount (%2$d), because it is the "was" figure shown struck through beside it. Equal or lower means there is no discount to display.', 'surecart' ),
					$scratch,
					$against
				)
			);
		}

		return $scratch;
	}

	/**
	 * Refuse unless the current user holds a meta capability on this one object, not just the general one.
	 *
	 * @param string $capability A meta capability, e.g. `edit_post`.
	 * @param int    $object_id  The object it applies to.
	 *
	 * @return \WP_Error|null
	 */
	protected function forbid_unless_can( string $capability, int $object_id ): ?\WP_Error {
		if ( current_user_can( $capability, $object_id ) ) {
			return null;
		}

		return new \WP_Error( 'forbidden', __( 'You are not allowed to access that page.', 'surecart' ), array( 'status' => 403 ) );
	}

	/**
	 * Extract a detailed error message from a WP_Error, including validation errors.
	 *
	 * @param \WP_Error $wp_error The WP_Error to process.
	 * @return \WP_Error A WP_Error with a detailed, combined message.
	 */
	protected function extract_detailed_error( \WP_Error $wp_error ): \WP_Error {
		$messages = $wp_error->get_error_messages();

		// If there's only one message, return as-is.
		if ( count( $messages ) <= 1 ) {
			return $wp_error;
		}

		// Combine all messages: skip the generic first message if there are field-level details.
		// Deduplicate to avoid repeated messages (e.g. "Amount is invalid. Amount is invalid.").
		$detail_messages = array_unique( array_slice( $messages, 1 ) );
		$combined        = implode( ' ', $detail_messages );

		return new \WP_Error(
			$wp_error->get_error_code(),
			$combined,
			$wp_error->get_error_data()
		);
	}

	/**
	 * Normalize ability input that may be a JSON string or an array (e.g. from form fields).
	 *
	 * @param mixed $value Raw input.
	 *
	 * @return array|null The decoded or original array, or null if not a valid array.
	 */
	protected function parse_json_or_array( $value ): ?array {
		if ( is_string( $value ) ) {
			$value = json_decode( $value, true );
		}
		return is_array( $value ) ? $value : null;
	}

	/**
	 * Recursively sanitize and structurally validate a filter rule tree.
	 *
	 * @param mixed $rules The raw rule tree (condition or group).
	 * @param int   $depth Current recursion depth, used to bound deeply nested input.
	 * @return array|\WP_Error Clean rule tree, or WP_Error if structurally invalid.
	 */
	protected function sanitize_rule_tree( $rules, $depth = 0 ) {
		if ( $depth > 10 ) {
			return $this->error( 'invalid_filter', __( 'Filter rule tree is too deeply nested.', 'surecart' ) );
		}

		if ( ! is_array( $rules ) || empty( $rules ) ) {
			return $this->error( 'invalid_filter', __( 'The filter must be a condition or group object.', 'surecart' ) );
		}

		$type = sanitize_text_field( $rules['type'] ?? '' );

		if ( 'group' === $type ) {
			$combinator = sanitize_text_field( $rules['combinator'] ?? '' );
			if ( ! in_array( $combinator, array( 'and', 'or' ), true ) ) {
				return $this->error( 'invalid_filter', __( 'A group combinator must be "and" or "or".', 'surecart' ) );
			}

			$conditions = $rules['conditions'] ?? array();
			if ( ! is_array( $conditions ) || empty( $conditions ) ) {
				return $this->error( 'invalid_filter', __( 'A group must have at least one condition.', 'surecart' ) );
			}

			if ( count( $conditions ) > 50 ) {
				return $this->error( 'invalid_filter', __( 'A group has too many conditions (max 50).', 'surecart' ) );
			}

			$clean = array();
			foreach ( $conditions as $condition ) {
				$sanitized = $this->sanitize_rule_tree( $condition, $depth + 1 );
				if ( is_wp_error( $sanitized ) ) {
					return $sanitized;
				}
				$clean[] = $sanitized;
			}

			return array(
				'type'       => 'group',
				'combinator' => $combinator,
				'conditions' => $clean,
			);
		}

		if ( 'condition' === $type ) {
			$value = $rules['comparison_value'] ?? '';
			return array(
				'type'             => 'condition',
				'attribute_name'   => sanitize_text_field( $rules['attribute_name'] ?? '' ),
				'operator_label'   => sanitize_text_field( $rules['operator_label'] ?? '' ),
				'comparison_value' => is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '',
			);
		}

		return $this->error( 'invalid_filter', __( 'Each rule must have a type of "condition" or "group".', 'surecart' ) );
	}

	/**
	 * Validate a date string is in YYYY-MM-DD format.
	 *
	 * @param string $date The date string to validate.
	 *
	 * @return bool
	 */
	protected function is_valid_date( string $date ): bool {
		$d = \DateTime::createFromFormat( 'Y-m-d', $date );
		return $d && $d->format( 'Y-m-d' ) === $date;
	}

	/**
	 * Validate and normalize stats query args from ability input.
	 *
	 * @param array $input The raw ability input.
	 * @return array|\WP_Error Normalized args array, or WP_Error on validation failure.
	 */
	protected function resolve_stats_args( array $input ) {
		$allowed_intervals = array( 'hour', 'day', 'week', 'month', 'year' );
		$interval          = sanitize_text_field( $input['interval'] ?? 'day' );
		if ( ! in_array( $interval, $allowed_intervals, true ) ) {
			return $this->error(
				'invalid_interval',
				/* translators: %s: comma-separated list of valid interval values */
				sprintf( __( 'Invalid interval. Allowed values: %s', 'surecart' ), implode( ', ', $allowed_intervals ) )
			);
		}

		// The statistics API rejects a report without both dates, so a missing one gets a default.
		$end_date = sanitize_text_field( $input['end_date'] ?? '' );
		if ( '' === $end_date ) {
			$end_date = gmdate( 'Y-m-d' );
		} elseif ( ! $this->is_valid_date( $end_date ) ) {
			return $this->error( 'invalid_date', __( 'end_date must be in YYYY-MM-DD format.', 'surecart' ) );
		}

		$start_date = sanitize_text_field( $input['start_date'] ?? '' );
		if ( '' === $start_date ) {
			$start_date = gmdate( 'Y-m-d', strtotime( $end_date . ' -30 days' ) );
		} elseif ( ! $this->is_valid_date( $start_date ) ) {
			return $this->error( 'invalid_date', __( 'start_date must be in YYYY-MM-DD format.', 'surecart' ) );
		}

		if ( $start_date > $end_date ) {
			return $this->error( 'invalid_date', __( 'start_date must be on or before end_date.', 'surecart' ) );
		}

		return array(
			'interval' => $interval,
			'start_at' => $start_date,
			'end_at'   => $end_date,
		);
	}

	/**
	 * The `view` parameter every list ability accepts, for its input schema.
	 *
	 * @return array
	 */
	protected function view_parameter(): array {
		return array(
			'type'        => 'string',
			'enum'        => array( 'compact', 'full' ),
			// full keeps existing callers' responses unchanged; the instructions steer toward compact.
			'default'     => 'full',
			'description' => __( 'compact returns the fields needed to identify, price and link a record — enough to browse a whole catalogue, and what you want when listing. full (default) returns the entire object, which is 10-15 KB per record; ask for it for one known record, never for a page of them.', 'surecart' ),
		);
	}

	/**
	 * Reduce a model to a named set of fields, in that order.
	 *
	 * A field may be pulled from a nested object as `'wp_post_id' => 'post.ID'`. Null and missing
	 * values are omitted rather than emitted as null.
	 *
	 * @param mixed $model The model.
	 * @param array $keys  Field names to keep, in output order; or output name => dotted path.
	 * @return array
	 */
	protected function project( $model, array $keys ): array {
		$data      = $this->model_to_array( $model );
		$projected = array();

		foreach ( $keys as $name => $path ) {
			// A plain list entry is its own path: array( 'id' ) means id => id.
			if ( is_int( $name ) ) {
				$name = $path;
			}

			$value = $this->dig( $data, (string) $path );

			if ( null !== $value ) {
				$projected[ $name ] = $value;
			}
		}

		return $projected;
	}

	/**
	 * Read a dotted path out of a model's data, tolerating objects and arrays alike.
	 *
	 * @param mixed  $data The data to read from.
	 * @param string $path Dot-separated path, e.g. `post.ID`.
	 * @return mixed|null Null when any step of the path is missing.
	 */
	protected function dig( $data, string $path ) {
		foreach ( explode( '.', $path ) as $segment ) {
			if ( is_object( $data ) ) {
				$data = $data->{$segment} ?? null;
			} elseif ( is_array( $data ) ) {
				$data = $data[ $segment ] ?? null;
			} else {
				return null;
			}

			if ( null === $data ) {
				return null;
			}
		}

		return $data;
	}

	/**
	 * Project a whole page of models, or return them whole when `full` was asked for.
	 *
	 * @param array  $models The models.
	 * @param array  $keys   The compact field set.
	 * @param string $view   The requested view.
	 *
	 * @return array
	 */
	protected function project_all( array $models, array $keys, $view ): array {
		if ( 'full' === $view ) {
			return array_map( array( $this, 'model_to_array' ), $models );
		}

		return array_map(
			function ( $model ) use ( $keys ) {
				return $this->project( $model, $keys );
			},
			$models
		);
	}

	/**
	 * Convert a model object to an array, handling nested objects.
	 *
	 * @param mixed $model The model or data to convert.
	 *
	 * @return array
	 */
	protected function model_to_array( $model ): array {
		if ( is_array( $model ) ) {
			return $model;
		}

		if ( $model instanceof \JsonSerializable ) {
			$data = $model->jsonSerialize();
			return is_array( $data ) ? $data : array();
		}

		if ( is_object( $model ) ) {
			return (array) $model;
		}

		return array();
	}
}
