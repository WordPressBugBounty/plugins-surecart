<?php

namespace SureCart\CustomerDashboard\Resources;

/**
 * The resources the block dashboard can render.
 */
class ResourceRegistry {
	/**
	 * Instantiated resources, keyed by name.
	 *
	 * @var Resource[]|null
	 */
	protected $resources;

	/**
	 * A resource by name.
	 *
	 * @param string $name Resource name.
	 *
	 * @return Resource|null
	 */
	public function get( string $name ): ?Resource {
		return $this->all()[ $name ] ?? null;
	}

	/**
	 * All resources, keyed by name.
	 *
	 * @return Resource[]
	 */
	public function all(): array {
		if ( null !== $this->resources ) {
			return $this->resources;
		}

		/**
		 * Filter the customer dashboard resource classes.
		 *
		 * @param array $classes name => class implementing Resource.
		 */
		$classes = (array) apply_filters(
			'surecart/customer_dashboard/resources',
			[
				'order'          => OrderResource::class,
				'invoice'        => InvoiceResource::class,
				'charge'         => ChargeResource::class,
				'subscription'   => SubscriptionResource::class,
				'payment_method' => PaymentMethodResource::class,
				'download'       => DownloadResource::class,
				'download_file'  => FileResource::class,
				'license'        => LicenseResource::class,
				'activation'     => ActivationResource::class,
				'customer'       => CustomerResource::class,
			]
		);

		$this->resources = [];
		foreach ( $classes as $name => $class ) {
			$resource = is_string( $class ) && class_exists( $class ) ? new $class() : $class;
			if ( $resource instanceof Resource ) {
				$this->resources[ $name ] = $resource;
			}
		}

		return $this->resources;
	}

	/**
	 * Labels and samples for the block editor, which renders fields without data.
	 *
	 * @return array
	 */
	public function editorConfig(): array {
		$config = [];
		foreach ( $this->all() as $name => $resource ) {
			$config[ $name ] = [
				'label'        => $resource->label(),
				'emptyMessage' => $resource->emptyMessage(),
				'recordTitle'  => $resource->recordTitle(),
				'columns'      => $resource->columns(),
				'stacked'      => $resource instanceof AbstractResource ? $resource->stacked() : [],
				'fields'       => array_map(
					fn( $field ) => [
						'label'   => $field['label'] ?? '',
						'sample'  => $field['sample'] ?? '',
						'badge'   => $field['badge'] ?? '',
						'preview' => isset( $field['preview'] ) && is_callable( $field['preview'] ) ? (string) call_user_func( $field['preview'] ) : '',
					],
					$resource->fields()
				),
				'actions'      => array_map( fn( $action ) => [ 'label' => $action['label'] ?? '' ], $resource->actions() ),
			];
		}
		return $config;
	}
}
