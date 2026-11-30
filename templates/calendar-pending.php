<?php
/**
 * Monthly calendar for a month that is not published yet.
 *
 * Shown instead of calendar-month.php while the month is unconfirmed, so
 * visitors never take repeating entries for the final schedule.
 * Copy to your theme as duty-schedule-board/calendar-pending.php to customise.
 * Available: $args (see the dutysched_calendar_args filter) + $args['pending_text'].
 *
 * @package duty-schedule-board
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div id="<?php echo esc_attr( $args['anchor'] ); ?>" class="dsb-calendar is-pending<?php echo $args['extra_class'] ? ' ' . esc_attr( $args['extra_class'] ) : ''; ?>">

	<div class="dsb-calendar__head">
		<?php if ( $args['nav'] && '' !== $args['prev_url'] ) : ?>
			<a class="dsb-calendar__nav dsb-calendar__nav--prev" href="<?php echo esc_url( $args['prev_url'] ); ?>"
				rel="nofollow">&laquo; <?php echo esc_html( $args['prev_label'] ); ?></a>
		<?php elseif ( $args['nav'] ) : ?>
			<span class="dsb-calendar__nav dsb-calendar__nav--none" aria-hidden="true">&laquo; <?php echo esc_html( $args['prev_label'] ); ?></span>
		<?php endif; ?>

		<p class="dsb-calendar__month"><?php echo esc_html( $args['month_label'] ); ?></p>

		<?php if ( $args['nav'] && '' !== $args['next_url'] ) : ?>
			<a class="dsb-calendar__nav dsb-calendar__nav--next" href="<?php echo esc_url( $args['next_url'] ); ?>"
				rel="nofollow"><?php echo esc_html( $args['next_label'] ); ?> &raquo;</a>
		<?php elseif ( $args['nav'] ) : ?>
			<span class="dsb-calendar__nav dsb-calendar__nav--none" aria-hidden="true"><?php echo esc_html( $args['next_label'] ); ?> &raquo;</span>
		<?php endif; ?>
	</div>

	<p class="dsb-pending"><?php echo esc_html( $args['pending_text'] ); ?></p>
</div>
