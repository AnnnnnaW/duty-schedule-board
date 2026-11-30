<?php
/**
 * Today's duty roster for a month that is not published yet.
 *
 * Copy to your theme as duty-schedule-board/today-pending.php to customise.
 * Available: $args (see the dutysched_today_args filter) + $args['pending_text'].
 *
 * @package duty-schedule-board
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="dsb-today is-pending<?php echo $args['extra_class'] ? ' ' . esc_attr( $args['extra_class'] ) : ''; ?>">

	<?php if ( '' !== trim( $args['title'] ) ) : ?>
		<p class="dsb-today__title"><?php echo esc_html( $args['title'] ); ?></p>
	<?php endif; ?>

	<?php if ( $args['show_date'] ) : ?>
		<p class="dsb-today__date"><?php echo esc_html( $args['date_label'] ); ?></p>
	<?php endif; ?>

	<p class="dsb-pending"><?php echo esc_html( $args['pending_text'] ); ?></p>
</div>
