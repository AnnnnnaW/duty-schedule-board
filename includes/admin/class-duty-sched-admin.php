<?php
/**
 * Admin bootstrap: menu, assets and helpers shared by every screen.
 *
 * Each screen lives in its own class:
 *   Duty_Sched_Admin_Calendar   month view (edit one day at a time)
 *   Duty_Sched_Admin_Rules      repeating entries
 *   Duty_Sched_Admin_Week       hours and cell colour per weekday
 *   Duty_Sched_Admin_Calendars  add / rename / delete calendars
 *   Duty_Sched_Admin_Settings   wording, slot mode, updates
 *   Duty_Sched_Admin_Help       how to use
 *
 * @package duty-schedule-board
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Duty_Sched_Admin {

	const MENU_SLUG     = 'dutysched-calendar';
	const RULES_SLUG    = 'dutysched-rules';
	const CALS_SLUG     = 'dutysched-calendars';
	const WEEK_SLUG     = 'dutysched-week';
	const SETTINGS_SLUG = 'dutysched-settings';
	const HELP_SLUG     = 'dutysched-help';

	/** Hook suffixes of the screens that need our assets. */
	private static $hooks = array();

	/**
	 * Capability required to manage the schedule.
	 *
	 * @return string
	 */
	public static function capability() {
		/**
		 * Filter the capability required to edit the duty schedule.
		 *
		 * @param string $capability Capability name.
		 */
		return apply_filters( 'dutysched_capability', 'edit_others_posts' );
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_notices', array( __CLASS__, 'pending_month_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( DUTYSCHED_PLUGIN_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * "Calendar" link on the plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( self::url( self::MENU_SLUG ) ) . '">' . esc_html__( 'Calendar', 'duty-schedule-board' ) . '</a>'
		);

		return $links;
	}

	/**
	 * Admin menu. Each screen handles its POST on its own load-{hook}.
	 */
	public static function register_menu() {
		$cap = self::capability();

		$top = add_menu_page(
			__( 'Duty Schedule', 'duty-schedule-board' ),
			__( 'Duty Schedule', 'duty-schedule-board' ),
			$cap,
			self::MENU_SLUG,
			array( 'Duty_Sched_Admin_Calendar', 'render' ),
			'dashicons-calendar-alt',
			26
		);
		if ( $top ) {
			self::$hooks[] = $top;
		}

		// Screens that load our CSS / JS.
		$screens = array(
			self::MENU_SLUG  => array( __( 'Calendar', 'duty-schedule-board' ), 'Duty_Sched_Admin_Calendar' ),
			self::RULES_SLUG => array( __( 'Repeating', 'duty-schedule-board' ), 'Duty_Sched_Admin_Rules' ),
			self::WEEK_SLUG  => array( __( 'Weekdays', 'duty-schedule-board' ), 'Duty_Sched_Admin_Week' ),
			self::CALS_SLUG  => array( __( 'Calendars', 'duty-schedule-board' ), 'Duty_Sched_Admin_Calendars' ),
		);
		foreach ( $screens as $slug => $screen ) {
			$hook = self::add_screen( $slug, $screen[0], $screen[1] );
			if ( $hook ) {
				self::$hooks[] = $hook;
			}
		}

		// WordPress's own screens for people and categories, under our menu.
		$staff_label = Duty_Sched_Settings::get( 'staff_label' );
		add_submenu_page( self::MENU_SLUG, $staff_label, $staff_label, $cap, 'edit.php?post_type=' . Duty_Sched_Staff::POST_TYPE );

		if ( Duty_Sched_Settings::get( 'enable_group' ) ) {
			$group_label = Duty_Sched_Settings::get( 'group_label' );
			add_submenu_page( self::MENU_SLUG, $group_label, $group_label, $cap, 'edit-tags.php?taxonomy=' . Duty_Sched_Staff::TAXONOMY . '&post_type=' . Duty_Sched_Staff::POST_TYPE );
		}

		self::add_screen( self::SETTINGS_SLUG, __( 'Settings', 'duty-schedule-board' ), 'Duty_Sched_Admin_Settings' );
		self::add_screen( self::HELP_SLUG, __( 'How to use', 'duty-schedule-board' ), 'Duty_Sched_Admin_Help' );
	}

	/**
	 * Add one of our screens to the menu. Its class renders it, and handles
	 * its form (handle_post) before anything is printed.
	 *
	 * @param string $slug  Page slug.
	 * @param string $title Menu and page title.
	 * @param string $class Screen class.
	 * @return string|false Hook suffix.
	 */
	private static function add_screen( $slug, $title, $class ) {
		$hook = add_submenu_page( self::MENU_SLUG, $title, $title, self::capability(), $slug, array( $class, 'render' ) );
		if ( $hook && method_exists( $class, 'handle_post' ) ) {
			add_action( 'load-' . $hook, array( $class, 'handle_post' ) );
		}
		return $hook;
	}

	/**
	 * Admin assets, only on our screens.
	 *
	 * @param string $hook_suffix Current screen hook.
	 */
	public static function enqueue( $hook_suffix ) {
		// A person's edit screen only needs the styles (own hours table).
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && 'post' === $screen->base && Duty_Sched_Staff::POST_TYPE === $screen->post_type ) {
			wp_enqueue_style( 'dutysched-admin', DUTYSCHED_PLUGIN_URL . 'assets/css/admin.css', array(), DUTYSCHED_VERSION );
			return;
		}

		if ( ! in_array( $hook_suffix, self::$hooks, true ) ) {
			return;
		}

		wp_enqueue_style( 'dutysched-admin', DUTYSCHED_PLUGIN_URL . 'assets/css/admin.css', array(), DUTYSCHED_VERSION );
		wp_enqueue_script( 'dutysched-admin', DUTYSCHED_PLUGIN_URL . 'assets/js/admin.js', array(), DUTYSCHED_VERSION, true );

		wp_localize_script(
			'dutysched-admin',
			'dutyschedAdmin',
			array(
				/* translators: %s: staff name. */
				'removeLabel'  => __( 'Remove %s', 'duty-schedule-board' ),
				'confirmCopy'  => __( 'Copy last month onto this month? Days are matched by weekday and week number.', 'duty-schedule-board' ),
				'confirmClear' => __( 'Delete every entry in this month?', 'duty-schedule-board' ),
				'confirmReset' => __( 'Undo every one-day change in this month? The days go back to the repeating entries.', 'duty-schedule-board' ),
				'unsaved'      => __( 'This day has unsaved changes. Close without saving?', 'duty-schedule-board' ),
			)
		);
	}

	/**
	 * Warn when the current month of a calendar is not published, because
	 * the site then shows "being prepared" instead of the schedule. Shown on
	 * the dashboard and our screens (the calendar screen has its own bar).
	 */
	public static function pending_month_notice() {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$page   = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$ours   = in_array( $page, array( self::RULES_SLUG, self::WEEK_SLUG, self::CALS_SLUG, self::SETTINGS_SLUG, self::HELP_SLUG ), true );
		if ( ! $ours && ! ( $screen && 'dashboard' === $screen->id ) ) {
			return;
		}

		$pending = Duty_Sched_Calendars::pending_this_month();
		if ( empty( $pending ) ) {
			return;
		}

		$ym    = Duty_Sched_Data::this_month();
		$links = array();
		foreach ( $pending as $cal ) {
			$links[] = '<a href="' . esc_url( self::url( self::MENU_SLUG, array( 'cal' => $cal['id'], 'ym' => $ym ) ) ) . '">' . esc_html( $cal['name'] ) . '</a>';
		}

		echo '<div class="notice notice-warning dsb-pending-notice"><p><strong>' . esc_html__( 'Duty Schedule:', 'duty-schedule-board' ) . '</strong> ';
		printf(
			/* translators: 1: month, 2: list of calendar links. */
			esc_html__( '%1$s is not published, so the site shows "being prepared" for: %2$s. Open the calendar, check it and publish it.', 'duty-schedule-board' ),
			esc_html( Duty_Sched_Data::month_label( $ym ) ),
			implode( ', ', $links ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		);
		echo '</p></div>';
	}

	/**
	 * URL of one of our screens.
	 *
	 * @param string $page Page slug.
	 * @param array  $args Extra query args.
	 * @return string
	 */
	public static function url( $page, $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Redirect back to a screen with a message, then stop.
	 *
	 * @param string $page Page slug.
	 * @param array  $args Query args (dutysched_msg etc.).
	 */
	public static function redirect( $page, $args = array() ) {
		wp_safe_redirect( self::url( $page, $args ) );
		exit;
	}

	/**
	 * Stop unless the current user may edit the schedule.
	 */
	public static function require_capability() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to edit the duty schedule.', 'duty-schedule-board' ) );
		}
	}

	/**
	 * Message key passed back after a redirect.
	 *
	 * @return string
	 */
	public static function message() {
		return isset( $_GET['dutysched_msg'] ) ? sanitize_key( wp_unslash( $_GET['dutysched_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Print a dismissible notice.
	 *
	 * @param string $text Message.
	 * @param string $type success|error|warning.
	 */
	public static function notice( $text, $type = 'success' ) {
		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $type ),
			esc_html( $text )
		);
	}

	/**
	 * Calendar currently being shown (?cal=ID, otherwise the default).
	 *
	 * @return int
	 */
	public static function current_calendar_id() {
		$id = isset( $_REQUEST['cal'] ) ? absint( wp_unslash( $_REQUEST['cal'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return Duty_Sched_Calendars::resolve_id( $id );
	}

	/**
	 * Calendar a form was posted for. Stops when it no longer exists (for
	 * example deleted in another tab), so nothing lands in another calendar.
	 *
	 * @return int
	 */
	public static function posted_calendar_id() {
		$id = isset( $_POST['cal'] ) ? absint( wp_unslash( $_POST['cal'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by the caller.
		$id = Duty_Sched_Calendars::writable_id( $id );

		if ( ! $id ) {
			wp_die(
				esc_html__( 'That calendar no longer exists.', 'duty-schedule-board' ),
				'',
				array(
					'response'  => 400,
					'back_link' => true,
				)
			);
		}

		return $id;
	}

	/**
	 * Screen title, with the calendar name when there are several.
	 *
	 * @param string $title    Screen title.
	 * @param array  $calendar Calendar.
	 */
	public static function render_title( $title, $calendar ) {
		?>
		<h1>
			<?php echo esc_html( $title ); ?>
			<?php if ( $calendar && Duty_Sched_Calendars::count() > 1 ) : ?>
				<span class="dsb-title-cal"><?php echo esc_html( $calendar['name'] ); ?></span>
			<?php endif; ?>
		</h1>
		<?php
	}

	/**
	 * Tabs to switch calendar (only when there is more than one).
	 *
	 * @param string $page    Page slug the tabs link to.
	 * @param int    $current Current calendar ID.
	 * @param array  $args    Extra query args to keep (e.g. ym).
	 */
	public static function render_calendar_tabs( $page, $current, $args = array() ) {
		$calendars = Duty_Sched_Calendars::all();
		if ( count( $calendars ) < 2 ) {
			return;
		}
		?>
		<nav class="nav-tab-wrapper dsb-tabs" aria-label="<?php esc_attr_e( 'Calendars', 'duty-schedule-board' ); ?>">
			<?php foreach ( $calendars as $cal ) : ?>
				<?php $active = (int) $cal['id'] === (int) $current; ?>
				<a href="<?php echo esc_url( self::url( $page, array_merge( array( 'cal' => $cal['id'] ), $args ) ) ); ?>"
					class="nav-tab<?php echo $active ? ' nav-tab-active' : ''; ?>"<?php echo $active ? ' aria-current="page"' : ''; ?>>
					<?php echo esc_html( $cal['name'] ); ?>
				</a>
			<?php endforeach; ?>
			<a href="<?php echo esc_url( self::url( self::CALS_SLUG ) ); ?>" class="dsb-tabs__manage">
				<?php esc_html_e( 'Manage calendars', 'duty-schedule-board' ); ?>
			</a>
		</nav>
		<?php
	}

	/**
	 * Short text for a slot: "Closed", "Sato, Suzuki" or the note.
	 *
	 * @param array $slot Slot (or rule: same keys).
	 * @return string
	 */
	public static function slot_summary( $slot ) {
		if ( ! empty( $slot['is_closed'] ) ) {
			$text = Duty_Sched_Settings::get( 'closed_text' );
		} else {
			$names = Duty_Sched_Staff::get_display_names( $slot['staff_ids'], false );
			$text  = empty( $names ) ? Duty_Sched_Settings::get( 'empty_text' ) : implode( Duty_Sched_Settings::get( 'separator' ), $names );
		}

		if ( '' !== (string) $slot['note'] ) {
			$text .= ' (' . $slot['note'] . ')';
		}

		return $text;
	}

	/**
	 * Weekend colouring class.
	 *
	 * @param int $dow 0 = Sunday.
	 * @return string
	 */
	public static function dow_class( $dow ) {
		if ( 0 === (int) $dow ) {
			return 'dsb-sun';
		}
		if ( 6 === (int) $dow ) {
			return 'dsb-sat';
		}
		return '';
	}
}
