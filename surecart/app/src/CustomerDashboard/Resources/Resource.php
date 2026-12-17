<?php

namespace SureCart\CustomerDashboard\Resources;

/**
 * Something the customer dashboard can list, show, and render fields and actions for.
 */
interface Resource {
	/**
	 * Unique key, matching the route `model` when the resource has a screen.
	 *
	 * @return string
	 */
	public function name(): string;

	/**
	 * Default list heading.
	 *
	 * @return string
	 */
	public function label(): string;

	/**
	 * Icon name shown with the empty list message.
	 *
	 * @return string
	 */
	public function icon(): string;

	/**
	 * Message shown when the list is empty.
	 *
	 * @return string
	 */
	public function emptyMessage(): string;

	/**
	 * The record the current URL points at.
	 *
	 * @return object|\WP_Error|null Null when the URL is not about this resource.
	 */
	public function record();

	/**
	 * One page of the current customer's items.
	 *
	 * @param array $args {
	 *     @type int $page     Page number.
	 *     @type int $per_page Items per page.
	 * }
	 *
	 * @return array|\WP_Error { @type array $items, @type int $page, @type int $pages }
	 */
	public function items( array $args );

	/**
	 * Field keys a new list of this resource shows.
	 *
	 * @return string[]
	 */
	public function columns(): array;

	/**
	 * Renderable fields: key => [ label, sample, render( $item ): string (escaped HTML) ].
	 *
	 * @return array
	 */
	public function fields(): array;

	/**
	 * Actions: key => [ label, visible( $item ): bool, and href( $item ) or request( $item ) ].
	 *
	 * Optional: target (for href), confirm (dialog text), confirm_toggle [ name, label, description ]
	 * (a checkbox in that dialog setting a request field), redirect( $item ), follow_response_url.
	 *
	 * @return array
	 */
	public function actions(): array;

	/**
	 * Short name of one item for accessible link and button names, e.g. "#1001", or ''.
	 *
	 * @param object $item Item.
	 *
	 * @return string
	 */
	public function title( $item ): string;

	/**
	 * Links in a list's header, e.g. "Add" for payment methods: key => [ label, icon, href ].
	 *
	 * @param array $items The listed items.
	 *
	 * @return array
	 */
	public function listActions( array $items ): array;

	/**
	 * Heading of a record screen, e.g. "Current Plan".
	 *
	 * @return string
	 */
	public function recordTitle(): string;

	/**
	 * Links beside a record's heading, from its actions: key => [ label, icon, href ].
	 *
	 * @param object $record Record.
	 *
	 * @return array
	 */
	public function recordActions( $record ): array;

	/**
	 * Detail screen URL for an item, or '' when the resource has none.
	 *
	 * @param object $item Item.
	 *
	 * @return string
	 */
	public function url( $item ): string;
}
