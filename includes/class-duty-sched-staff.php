<?php
/**
 * Staff directory: custom post type + optional grouping taxonomy.
 *
 * @package duty-schedule-board
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Duty_Sched_Staff {

	const POST_TYPE = 'dutysched_staff';
	const TAXONOMY  = 'dutysched_group';
	const META_ROLE = '_dutysched_role';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'save_meta' ), 10, 2 );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'column_content' ), 10, 2 );
	}

	/**
	 * Register the post type and taxonomy, labelled from the plugin settings.
	 */
	public static function register() {
		$staff = Duty_Sched_Settings::get( 'staff_label' );
		$group = Duty_Sched_Settings::get( 'group_label' );

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'          => $staff,
					'singular_name' => $staff,
					/* translators: %s: staff label, e.g. "Staff". */
					'add_new_item'  => sprintf( __( 'Add %s', 'duty-schedule-board' ), $staff ),
					/* translators: %s: staff label. */
					'edit_item'     => sprintf( __( 'Edit %s', 'duty-schedule-board' ), $staff ),
					'add_new'       => __( 'Add new', 'duty-schedule-board' ),
					'all_items'     => $staff,
					/* translators: %s: staff label. */
					'search_items'  => sprintf( __( 'Search %s', 'duty-schedule-board' ), $staff ),
					/* translators: %s: staff label. */
					'not_found'     => sprintf( __( 'No %s found.', 'duty-schedule-board' ), $staff ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => false, // Shown under the plugin menu instead.
				'supports'        => array( 'title', 'page-attributes' ),
				'capability_type' => 'post',
				'has_archive'     => false,
				'rewrite'         => false,
				'menu_icon'       => 'dashicons-groups',
			)
		);

		if ( ! Duty_Sched_Settings::get( 'enable_group' ) ) {
			return;
		}

		register_taxonomy(
			self::TAXONOMY,
			self::POST_TYPE,
			array(
				'labels'            => array(
					'name'          => $group,
					'singular_name' => $group,
					/* translators: %s: category label. */
					'add_new_item'  => sprintf( __( 'Add %s', 'duty-schedule-board' ), $group ),
					/* translators: %s: category label. */
					'search_items'  => sprintf( __( 'Search %s', 'duty-schedule-board' ), $group ),
				),
				'public'            => false,
				'show_ui'           => true,
				'show_in_menu'      => false,
				'show_admin_column' => false,
				'hierarchical'      => true,
				'rewrite'           => false,
			)
		);
	}

	/**
	 * Role/title meta box.
	 */
	public static function add_meta_box() {
		add_meta_box(
			'dutysched_staff_detail',
			__( 'Display options', 'duty-schedule-board' ),
			array( __CLASS__, 'render_meta_box' ),
			self::POST_TYPE,
			'normal',
			'default'
		);
	}

	/**
	 * Meta box markup.
	 *
	 * @param WP_Post $post Current post.
	 */
	public static function render_meta_box( $post ) {
		wp_nonce_field( 'dutysched_staff_meta', 'dutysched_staff_meta_nonce' );
		$role = get_post_meta( $post->ID, self::META_ROLE, true );
		?>
		<table class="form-table">
			<tr>
				<th><label for="dutysched_role"><?php esc_html_e( 'Role / prefix', 'duty-schedule-board' ); ?></label></th>
				<td>
					<input type="text" id="dutysched_role" name="dutysched_role" class="regular-text"
						value="<?php echo esc_attr( $role ); ?>">
					<p class="description">
						<?php esc_html_e( 'Optional. Shown in front of the name, e.g. "Dr." or "Manager".', 'duty-schedule-board' ); ?>
					</p>
				</td>
			</tr>
		</table>
		<p class="description">
			<?php esc_html_e( 'To change the order in the dropdowns, set "Order" in the Page Attributes box (lowest first).', 'duty-schedule-board' ); ?>
		</p>
		<?php
	}

	/**
	 * Save the role meta.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public static function save_meta( $post_id, $post ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! isset( $_POST['dutysched_staff_meta_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['dutysched_staff_meta_nonce'] ) ), 'dutysched_staff_meta' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$role = isset( $_POST['dutysched_role'] ) ? sanitize_text_field( wp_unslash( $_POST['dutysched_role'] ) ) : '';
		update_post_meta( $post_id, self::META_ROLE, $role );
	}

	/**
	 * List table columns.
	 *
	 * @param array $columns Existing columns.
	 * @return array
	 */
	public static function columns( $columns ) {
		$out = array(
			'cb'              => isset( $columns['cb'] ) ? $columns['cb'] : '',
			'title'           => Duty_Sched_Settings::get( 'staff_label' ),
			'dutysched_role'  => __( 'Role', 'duty-schedule-board' ),
		);

		if ( Duty_Sched_Settings::get( 'enable_group' ) ) {
			$out['dutysched_group'] = Duty_Sched_Settings::get( 'group_label' );
		}

		$out['menu_order'] = __( 'Order', 'duty-schedule-board' );

		return $out;
	}

	/**
	 * Column output.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 */
	public static function column_content( $column, $post_id ) {
		switch ( $column ) {
			case 'dutysched_role':
				echo esc_html( get_post_meta( $post_id, self::META_ROLE, true ) );
				break;
			case 'dutysched_group':
				$terms = get_the_terms( $post_id, self::TAXONOMY );
				if ( $terms && ! is_wp_error( $terms ) ) {
					echo esc_html( implode( ', ', wp_list_pluck( $terms, 'name' ) ) );
				}
				break;
			case 'menu_order':
				echo (int) get_post_field( 'menu_order', $post_id );
				break;
		}
	}

	/**
	 * Published staff, ordered for dropdowns. Cached per request.
	 *
	 * @return WP_Post[]
	 */
	public static function get_all() {
		static $cache = null;

		if ( null !== $cache ) {
			return $cache;
		}

		$cache = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
			)
		);

		return $cache;
	}

	/**
	 * Display name for one staff member.
	 *
	 * @param int  $staff_id  Post ID.
	 * @param bool $with_role Prefix the role when set.
	 * @return string Empty string when the post is missing or not published.
	 */
	public static function get_display_name( $staff_id, $with_role = true ) {
		$staff_id = (int) $staff_id;
		if ( $staff_id <= 0 ) {
			return '';
		}

		$post = get_post( $staff_id );
		if ( ! $post || self::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return '';
		}

		$name = $post->post_title;

		if ( $with_role ) {
			$role = get_post_meta( $staff_id, self::META_ROLE, true );
			if ( '' !== $role ) {
				/* translators: 1: role or title, 2: name. */
				$name = sprintf( _x( '%1$s %2$s', 'role and name', 'duty-schedule-board' ), $role, $name );
			}
		}

		/**
		 * Filter a staff display name.
		 *
		 * @param string $name      Display name.
		 * @param int    $staff_id  Post ID.
		 * @param bool   $with_role Whether the role was included.
		 */
		return apply_filters( 'dutysched_staff_display_name', $name, $staff_id, $with_role );
	}

	/**
	 * Display names for a list of IDs, skipping anything deleted or unpublished.
	 *
	 * @param int[] $staff_ids Post IDs.
	 * @param bool  $with_role Prefix the role when set.
	 * @return string[]
	 */
	public static function get_display_names( $staff_ids, $with_role = true ) {
		$names = array();

		foreach ( (array) $staff_ids as $id ) {
			$name = self::get_display_name( $id, $with_role );
			if ( '' !== $name ) {
				$names[] = $name;
			}
		}

		return $names;
	}
}
