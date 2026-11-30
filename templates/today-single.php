<?php
/**
 * Today's duty roster — no period split.
 *
 * Everyone on duty today is listed once, whether the site uses AM/PM slots or a
 * single all-day slot. Use this when the split does not matter to visitors.
 *
 * Copy to your theme as duty-schedule-board/today-single.php to customise.
 *
 * @package duty-schedule-board
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( $args['all_closed'] ) {
	$state = 'is-closed';
	$text  = $args['atts']['closed_text'];
} elseif ( ! empty( $args['all_people'] ) ) {
	$state = count( $args['all_people'] ) > 1 ? 'has-staff has-multiple' : 'has-staff';
	$text  = '';
} else {
	$state = 'is-empty';
	$text  = $args['atts']['empty_text'];
}

// Notes from every slot, de-duplicated.
$notes = array();
foreach ( $args['rows'] as $row ) {
	if ( '' !== $row['note'] && ! in_array( $row['note'], $notes, true ) ) {
		$notes[] = $row['note'];
	}
}
?>
<div class="dsb-single<?php echo $args['extra_class'] ? ' ' . esc_attr( $args['extra_class'] ) : ''; ?>">

	<?php if ( '' !== trim( $args['title'] ) ) : ?>
		<p class="dsb-single__title"><?php echo esc_html( $args['title'] ); ?></p>
	<?php endif; ?>

	<?php if ( $args['show_date'] ) : ?>
		<p class="dsb-single__date"><?php echo esc_html( $args['date_label'] ); ?></p>
	<?php endif; ?>

	<p class="dsb-single__name <?php echo esc_attr( $state ); ?>">
		<?php if ( '' !== $text ) : ?>
			<?php echo esc_html( $text ); ?>
		<?php else : ?>
			<?php echo Duty_Sched_Template::people_html( $args['all_people'], 'dsb-single__staff', $args['atts']['separator'], 'dsb-single__sep' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
		<?php endif; ?>
	</p>

	<?php if ( ! empty( $notes ) ) : ?>
		<p class="dsb-single__note"><?php echo esc_html( implode( ' / ', $notes ) ); ?></p>
	<?php endif; ?>
</div>
