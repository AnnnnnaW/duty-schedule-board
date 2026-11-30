<?php
/**
 * Today's duty roster — compact one-line layout.
 * Good for a header bar: "Today AM: Sato / PM: Closed".
 *
 * Copy to your theme as duty-schedule-board/today-inline.php to customise.
 *
 * @package duty-schedule-board
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<p class="dsb-inline<?php echo $args['extra_class'] ? ' ' . esc_attr( $args['extra_class'] ) : ''; ?>">
	<?php if ( '' !== trim( $args['title'] ) ) : ?>
		<span class="dsb-inline__title"><?php echo esc_html( $args['title'] ); ?></span>
	<?php endif; ?>

	<?php if ( $args['show_date'] ) : ?>
		<span class="dsb-inline__date"><?php echo esc_html( $args['date_label'] ); ?></span>
	<?php endif; ?>

	<?php foreach ( $args['rows'] as $row ) : ?>
		<span class="dsb-inline__item dsb-inline__item--<?php echo esc_attr( $row['period'] ); ?>">
			<?php if ( ! $args['is_allday'] ) : ?>
				<span class="dsb-inline__period"><?php echo esc_html( $row['label'] ); ?></span>
				<?php if ( ! empty( $row['hours'] ) ) : ?>
					<span class="dsb-inline__hours"><?php echo esc_html( $row['hours'] ); ?></span>
				<?php endif; ?>
			<?php endif; ?>
			<span class="dsb-inline__name <?php echo esc_attr( $row['state'] ); ?>">
				<?php if ( empty( $row['people'] ) ) : ?>
					<?php echo esc_html( $row['text'] ); ?>
				<?php else : ?>
					<?php echo Duty_Sched_Template::people_html( $row['people'], 'dsb-inline__staff', $args['atts']['separator'], 'dsb-inline__sep' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
				<?php endif; ?>
			</span>
			<?php if ( '' !== $row['note'] ) : ?>
				<span class="dsb-inline__note"><?php echo esc_html( $row['note'] ); ?></span>
			<?php endif; ?>
		</span>
	<?php endforeach; ?>
</p>
