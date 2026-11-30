<?php
/**
 * Monthly duty calendar.
 *
 * Copy to your theme as duty-schedule-board/calendar-month.php to customise.
 * Available: $args (see the dutysched_calendar_args filter).
 *
 * @package duty-schedule-board
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<?php
$dsb_font = isset( $args['font'] ) ? $args['font'] : array( 'enabled' => false, 'default' => 'm' );
?>
<div id="<?php echo esc_attr( isset( $args['anchor'] ) ? $args['anchor'] : 'dutysched-calendar' ); ?>"
	class="dsb-calendar dsb-size-<?php echo esc_attr( $dsb_font['default'] ); ?><?php echo $args['extra_class'] ? ' ' . esc_attr( $args['extra_class'] ) : ''; ?>"
	data-dsb-font="<?php echo esc_attr( $dsb_font['default'] ); ?>">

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

	<?php
	$dsb_legend_pos = ( isset( $args['legend_position'] ) && 'above' === $args['legend_position'] ) ? 'above' : 'below';
	$dsb_legend     = '';
	if ( ! empty( $args['legend'] ) ) {
		ob_start();
		?>
		<ul class="dsb-legend dsb-legend--<?php echo esc_attr( $dsb_legend_pos ); ?>" aria-label="<?php esc_attr_e( 'Colours', 'duty-schedule-board' ); ?>">
			<?php foreach ( $args['legend'] as $item ) : ?>
				<li class="dsb-legend__item" style="--dsb-person-color:<?php echo esc_attr( $item['color'] ); ?>;--dsb-person-tint:<?php echo esc_attr( isset( $item['tint'] ) ? $item['tint'] : $item['color'] ); ?>"><?php echo esc_html( $item['name'] ); ?></li>
			<?php endforeach; ?>
		</ul>
		<?php
		$dsb_legend = ob_get_clean();
	}
	$dsb_legend_top = 'above' === $dsb_legend_pos ? $dsb_legend : '';
	?>
	<?php if ( '' !== $dsb_legend_top || $dsb_font['enabled'] ) : ?>
		<div class="dsb-calendar__tools">
			<?php echo $dsb_legend_top; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>

			<?php if ( $dsb_font['enabled'] ) : ?>
				<div class="dsb-fontsize" role="group" aria-label="<?php esc_attr_e( 'Text size', 'duty-schedule-board' ); ?>">
					<span class="dsb-fontsize__label"><?php esc_html_e( 'Text size', 'duty-schedule-board' ); ?></span>
					<button type="button" class="dsb-fontsize__btn" data-dsb-size="s" aria-pressed="<?php echo 's' === $dsb_font['default'] ? 'true' : 'false'; ?>"><?php echo esc_html_x( 'S', 'text size', 'duty-schedule-board' ); ?></button>
					<button type="button" class="dsb-fontsize__btn" data-dsb-size="m" aria-pressed="<?php echo 'm' === $dsb_font['default'] ? 'true' : 'false'; ?>"><?php echo esc_html_x( 'M', 'text size', 'duty-schedule-board' ); ?></button>
					<button type="button" class="dsb-fontsize__btn" data-dsb-size="l" aria-pressed="<?php echo 'l' === $dsb_font['default'] ? 'true' : 'false'; ?>"><?php echo esc_html_x( 'L', 'text size', 'duty-schedule-board' ); ?></button>
				</div>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<table class="dsb-calendar__table">
		<?php if ( '' !== $args['caption'] ) : ?>
			<caption class="dsb-calendar__caption"><?php echo esc_html( $args['caption'] ); ?></caption>
		<?php endif; ?>

		<thead>
			<tr>
				<?php foreach ( $args['week_order'] as $dow ) : ?>
					<th scope="col" class="dsb-dow-<?php echo esc_attr( $dow ); ?>">
						<?php echo esc_html( $args['weekdays'][ $dow ] ); ?>
						<?php if ( ! empty( $args['week_hours'][ $dow ] ) ) : ?>
							<?php foreach ( $args['week_hours'][ $dow ] as $period => $hours ) : ?>
								<?php
								// "午前：08:30〜11:30" on one line, no gap after the colon.
								$hours_label = 'all' === $period ? '' : sprintf( /* translators: %s: slot label, e.g. "AM". */ _x( '%s:', 'slot label before hours', 'duty-schedule-board' ), Duty_Sched_Data::period_label( $period ) );
								?>
								<span class="dsb-calendar__hours dsb-calendar__hours--<?php echo esc_attr( $period ); ?>"><?php if ( '' !== $hours_label ) : ?><span class="dsb-calendar__hours-label"><?php echo esc_html( $hours_label ); ?></span><?php endif; ?><span class="dsb-calendar__hours-time"><?php echo esc_html( $hours ); ?></span></span>
							<?php endforeach; ?>
						<?php endif; ?>
					</th>
				<?php endforeach; ?>
			</tr>
		</thead>

		<tbody>
			<?php foreach ( $args['weeks'] as $week ) : ?>
				<tr>
					<?php
					foreach ( $week as $cell ) :
						if ( null === $cell ) :
							?>
							<td class="dsb-calendar__cell is-empty-day"></td>
							<?php
							continue;
						endif;

						$classes = array( 'dsb-calendar__cell', 'dsb-dow-' . $cell['dow'] );
						if ( $cell['is_today'] ) {
							$classes[] = 'is-today';
						}

						// Every slot closed: show the day once as closed instead of slot by slot.
						$closed_day = ! empty( $cell['closed'] );
						if ( $closed_day ) {
							$classes[] = 'is-closed-day';
						}

						// The day's colour (its weekday's, or its own).
						$cell_style = '';
						if ( ! empty( $cell['color'] ) ) {
							$classes[]  = 'has-cell-color';
							$classes[]  = Duty_Sched_Template::is_dark( $cell['color'] ) ? 'is-dark-cell' : 'is-light-cell';
							$cell_style = ' style="--dsb-cell-color:' . esc_attr( $cell['color'] ) . '"';
						}
						?>
						<td class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>"<?php echo $cell_style; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>>
							<span class="dsb-calendar__day"><?php echo esc_html( $cell['day'] ); ?><span class="dsb-calendar__dow"><?php echo esc_html( $args['weekdays'][ $cell['dow'] ] ); ?></span></span>

							<?php if ( $closed_day ) : ?>
								<span class="dsb-calendar__closed"><?php echo esc_html( $args['atts']['closed_text'] ); ?></span>
								<?php
								$notes = array_unique( array_filter( wp_list_pluck( $cell['slots'], 'note' ) ) );
								if ( $args['show_note'] && $notes ) :
									?>
									<span class="dsb-calendar__note"><?php echo esc_html( implode( ' / ', $notes ) ); ?></span>
								<?php endif; ?>
							<?php else : ?>
								<?php foreach ( $cell['slots'] as $slot ) : ?>
									<span class="dsb-calendar__slot dsb-calendar__slot--<?php echo esc_attr( $slot['period'] ); ?><?php echo $slot['is_closed'] ? ' is-closed' : ''; ?>">
										<?php if ( ! $args['is_allday'] || ! empty( $slot['hours'] ) ) : ?>
											<span class="dsb-calendar__slot-head">
												<?php if ( ! $args['is_allday'] ) : ?>
													<span class="dsb-calendar__period"><?php echo esc_html( $slot['label'] ); ?></span>
												<?php endif; ?>
												<?php if ( ! empty( $slot['hours'] ) ) : ?>
													<span class="dsb-calendar__slot-hours"><?php echo esc_html( $slot['hours'] ); ?></span>
												<?php endif; ?>
											</span>
										<?php endif; ?>
										<?php if ( ! empty( $slot['people'] ) ) : ?>
											<span class="dsb-calendar__name <?php echo esc_attr( $slot['state'] ); ?>">
												<?php echo Duty_Sched_Template::people_html( $slot['people'], 'dsb-calendar__person' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
											</span>
										<?php else : ?>
											<span class="dsb-calendar__name <?php echo esc_attr( $slot['state'] ); ?>"><?php echo esc_html( $slot['text'] ); ?></span>
										<?php endif; ?>
										<?php if ( $args['show_note'] && '' !== $slot['note'] ) : ?>
											<span class="dsb-calendar__note"><?php echo esc_html( $slot['note'] ); ?></span>
										<?php endif; ?>
									</span>
								<?php endforeach; ?>
							<?php endif; ?>
						</td>
					<?php endforeach; ?>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<?php
	$dsb_note        = isset( $args['note'] ) ? (string) $args['note'] : '';
	$dsb_legend_foot = 'below' === $dsb_legend_pos ? $dsb_legend : '';
	?>
	<?php if ( '' !== $dsb_note || '' !== $dsb_legend_foot ) : ?>
		<div class="dsb-calendar__foot">
			<?php if ( '' !== $dsb_note ) : ?>
				<div class="dsb-calendar__note-month"><?php echo nl2br( esc_html( $dsb_note ) ); ?></div>
			<?php endif; ?>
			<?php echo $dsb_legend_foot; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
		</div>
	<?php endif; ?>
</div>
