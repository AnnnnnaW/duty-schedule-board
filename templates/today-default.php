<?php
/**
 * Today's duty roster — default layout (one row per period).
 *
 * Copy this file to your theme as duty-schedule-board/today-default.php to customise it.
 * Available: $args (see the dutysched_today_args filter).
 *
 * @package duty-schedule-board
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="dsb-today<?php echo $args['extra_class'] ? ' ' . esc_attr( $args['extra_class'] ) : ''; ?>">

	<?php if ( '' !== trim( $args['title'] ) ) : ?>
		<p class="dsb-today__title"><?php echo esc_html( $args['title'] ); ?></p>
	<?php endif; ?>

	<?php if ( $args['show_date'] ) : ?>
		<p class="dsb-today__date"><?php echo esc_html( $args['date_label'] ); ?></p>
	<?php endif; ?>

	<dl class="dsb-today__list">
		<?php foreach ( $args['rows'] as $row ) : ?>
			<div class="dsb-today__row dsb-today__row--<?php echo esc_attr( $row['period'] ); ?>">
				<dt class="dsb-today__period">
					<?php echo esc_html( $row['label'] ); ?>
					<?php if ( ! empty( $row['hours'] ) ) : ?>
						<span class="dsb-today__hours"><?php echo esc_html( $row['hours'] ); ?></span>
					<?php endif; ?>
				</dt>
				<dd class="dsb-today__name <?php echo esc_attr( $row['state'] ); ?>">
					<?php if ( empty( $row['people'] ) ) : ?>
						<?php echo esc_html( $row['text'] ); ?>
					<?php else : ?>
						<?php echo Duty_Sched_Template::people_html( $row['people'], 'dsb-today__staff', $args['atts']['separator'], 'dsb-today__sep' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
					<?php endif; ?>
					<?php if ( '' !== $row['note'] ) : ?>
						<span class="dsb-today__note"><?php echo esc_html( $row['note'] ); ?></span>
					<?php endif; ?>
				</dd>
			</div>
		<?php endforeach; ?>
	</dl>
</div>
