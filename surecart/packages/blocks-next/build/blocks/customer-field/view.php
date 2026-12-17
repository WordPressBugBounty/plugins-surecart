<?php
// Fields like line items render lists, which only a div may hold.
$value_tag = 'div' === $tag_name ? 'div' : 'span';
?>
<<?php echo tag_escape( $tag_name ); ?> <?php echo get_block_wrapper_attributes( [ 'class' => 'sc-customer-field sc-customer-field--' . sanitize_html_class( $attributes['field'] ) ] ); ?>>
	<?php if ( ! empty( $attributes['showLabel'] ) ) : ?>
		<span class="sc-customer-field__label"><?php echo wp_kses( $label, [ 'strong' => [], 'em' => [] ] ); ?></span>
	<?php endif; ?>
	<<?php echo tag_escape( $value_tag ); ?> class="sc-customer-field__value"><?php echo $value; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fields return escaped HTML. ?></<?php echo tag_escape( $value_tag ); ?>>
</<?php echo tag_escape( $tag_name ); ?>>
