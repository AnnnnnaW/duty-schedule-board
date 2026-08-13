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
<div id="dutysched-calendar" class="dsb-calendar<?php echo $args['extra_class'] ? ' ' . esc_attr( $args['extra_class'] ) : ''; ?>">

	<div class="dsb-calendar__head">
		<?php if ( $args['nav'] ) : ?>
			<a class="dsb-calendar__nav dsb-calendar__nav--prev" href="<?php echo esc_url( $args['prev_url'] ); ?>"
				rel="nofollow">&laquo; <?php echo esc_html( $args['prev_label'] ); ?></a>
		<?php endif; ?>

		<p class="dsb-calendar__month"><?php echo esc_html( $args['month_label'] ); ?></p>

		<?php if ( $args['nav'] ) : ?>
			<a class="dsb-calendar__nav dsb-calendar__nav--next" href="<?php echo esc_url( $args['next_url'] ); ?>"
				rel="nofollow"><?php echo esc_html( $args['next_label'] ); ?> &raquo;</a>
		<?php endif; ?>
	</div>

	<table class="dsb-calendar__table">
		<?php if ( '' !== $args['caption'] ) : ?>
			<caption class="dsb-calendar__caption"><?php echo esc_html( $args['caption'] ); ?></caption>
		<?php endif; ?>

		<thead>
			<tr>
				<?php foreach ( $args['week_order'] as $dow ) : ?>
					<th scope="col" class="dsb-dow-<?php echo esc_attr( $dow ); ?>">
						<?php echo esc_html( $args['weekdays'][ $dow ] ); ?>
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
						?>
						<td class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>">
							<span class="dsb-calendar__day"><?php echo esc_html( $cell['day'] ); ?></span>

							<?php foreach ( $cell['slots'] as $slot ) : ?>
								<span class="dsb-calendar__slot dsb-calendar__slot--<?php echo esc_attr( $slot['period'] ); ?>">
									<?php if ( ! $args['is_allday'] ) : ?>
										<span class="dsb-calendar__period"><?php echo esc_html( $slot['label'] ); ?></span>
									<?php endif; ?>
									<span class="dsb-calendar__name <?php echo esc_attr( $slot['state'] ); ?>"><?php echo esc_html( $slot['text'] ); ?></span>
									<?php if ( $args['show_note'] && '' !== $slot['note'] ) : ?>
										<span class="dsb-calendar__note"><?php echo esc_html( $slot['note'] ); ?></span>
									<?php endif; ?>
								</span>
							<?php endforeach; ?>
						</td>
					<?php endforeach; ?>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</div>
