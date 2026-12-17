<?php

namespace SureCart\Abilities\Abilities;

use SureCart\AIBuilder\DesignGuide;
use SureCart\Abilities\Concerns\DescribesContentWorkflow;

/**
 * The AI Content Builder design guide, served to any AI client so nothing has to be installed.
 */
class GetDesignGuide extends AbstractAbility {
	use DescribesContentWorkflow;

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'surecart/get-design-guide';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'Get Design Guide', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return __( 'Read the guide to designing SureCart pages with the AI Content Builder: how a document is written, the patterns that work, worked examples and troubleshooting.', 'surecart' );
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
		return 'Call this once, before designing or changing any SureCart page, even if you have a copy of this guide from elsewhere: this one matches the store\'s installed version. Start with the default file. When the guide points at another file (a reference or an example), call again with that path in `file`; `files` lists every one. Fetch a file only when the guide says you need it, since the examples are long.' . $this->content_workflow();
	}

	/**
	 * {@inheritDoc}
	 */
	public function check_permission(): bool {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_input_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'file' => array(
					'type'        => 'string',
					'default'     => 'SKILL.md',
					'description' => __( 'The guide file to read, as listed in `files`, for example "references/authoring.md". Defaults to the overview.', 'surecart' ),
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
				'success' => array( 'type' => 'boolean' ),
				'file'    => array( 'type' => 'string' ),
				'content' => array( 'type' => 'string' ),
				'files'   => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $input The input data.
	 */
	public function execute( array $input ) {
		$guide   = new DesignGuide();
		$file    = sanitize_text_field( $input['file'] ?? 'SKILL.md' );
		$content = $guide->read( $file );

		if ( null === $content ) {
			return $this->error(
				'unknown_guide_file',
				sprintf(
					/* translators: 1: requested file, 2: available files. */
					__( '"%1$s" is not part of the design guide. Available files: %2$s.', 'surecart' ),
					$file,
					implode( ', ', $guide->files() )
				)
			);
		}

		return $this->success(
			array(
				'file'    => $file,
				'content' => $content,
				'files'   => $guide->files(),
			)
		);
	}
}
