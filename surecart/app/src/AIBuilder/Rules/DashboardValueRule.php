<?php

namespace SureCart\AIBuilder\Rules;

use SureCart\AIBuilder\ContentVocabulary;
use SureCart\AIBuilder\Vocabulary\CustomerDashboard;

/**
 * A dashboard field or action its list's resource doesn't have, which renders nothing.
 */
class DashboardValueRule implements Rule {
	/**
	 * Authored attribute and its block default, per element.
	 *
	 * @var array
	 */
	const CHECKED = array(
		'customer-field'  => array( 'field', 'number' ),
		'customer-action' => array( 'action', 'view' ),
	);

	/**
	 * {@inheritDoc}
	 *
	 * @param string $document    The authored document.
	 * @param string $destination Where it will render.
	 * @return Problem[]
	 */
	public function check( $document, $destination ) {
		if ( 'customer-dashboard' !== $destination ) {
			return array();
		}

		$processor  = new \WP_HTML_Tag_Processor( $document );
		$vocabulary = new CustomerDashboard();
		$resources  = array();
		$problems   = array();

		while ( $processor->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			$name = substr( strtolower( $processor->get_tag() ), strlen( ContentVocabulary::TAG_PREFIX ) );

			if ( in_array( $name, array( 'customer-list', 'customer-record' ), true ) ) {
				if ( $processor->is_tag_closer() ) {
					array_pop( $resources );
				} else {
					$resource    = $processor->get_attribute( 'resource' );
					$resources[] = is_string( $resource ) && '' !== $resource ? $resource : 'order';
				}
				continue;
			}

			// Outside a list or record it uses the screen's own record, which only the URL decides.
			if ( ! isset( self::CHECKED[ $name ] ) || $processor->is_tag_closer() || empty( $resources ) ) {
				continue;
			}

			list( $attribute, $default ) = self::CHECKED[ $name ];
			$resource                    = end( $resources );
			$value                       = $processor->get_attribute( $attribute );
			$value                       = is_string( $value ) && '' !== $value ? $value : $default;
			$allowed                     = $vocabulary->values( 'surecart/' . $name, $attribute )['values_by_resource'][ $resource ] ?? null;

			// An unknown resource is the enum check's problem, not this one's.
			if ( null === $allowed || in_array( $value, $allowed, true ) ) {
				continue;
			}

			$tag        = ContentVocabulary::TAG_PREFIX . $name;
			$problems[] = new Problem(
				sprintf(
					/* translators: 1: element tag, 2: attribute name, 3: value given, 4: resource name, 5: allowed values. */
					__( '<%1$s %2$s="%3$s"> renders nothing: resource "%4$s" has no such %2$s. Use one of: %5$s.', 'surecart' ),
					$tag,
					$attribute,
					$value,
					$resource,
					$allowed ? implode( ', ', $allowed ) : __( 'none — this resource has no actions', 'surecart' )
				),
				$tag
			);
		}

		return $problems;
	}
}
