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

	/** Calendars this person is offered on (empty = every calendar). */
	const META_CALENDARS = '_dutysched_calendars';

	/** Link to the person's profile page (optional). */
	const META_URL = '_dutysched_url';

	/** Category whose colour this person shows (when in several). */
	const META_COLOR_TERM = '_dutysched_color_term';

	/** Own hours of a person, per weekday and slot, when they differ from the calendar's. */
	const META_HOURS = '_dutysched_hours';

	/** Term meta: colour of a category, as #rrggbb. */
	const TERM_COLOR = 'dutysched_color';

	/** Published staff, cached for the request. */
	private static $all_cache = null;

	/** Colour category per person, cached for the request. */
	private static $color_cache = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );

		// Staff edit screen and list.
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'save_meta' ), 10, 2 );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'column_content' ), 10, 2 );

		// Category colour: field, saving, list column, colour picker.
		add_action( self::TAXONOMY . '_add_form_fields', array( __CLASS__, 'term_color_field_add' ) );
		add_action( self::TAXONOMY . '_edit_form_fields', array( __CLASS__, 'term_color_field_edit' ) );
		add_action( 'created_' . self::TAXONOMY, array( __CLASS__, 'save_term_color' ) );
		add_action( 'edited_' . self::TAXONOMY, array( __CLASS__, 'save_term_color' ) );
		add_filter( 'manage_edit-' . self::TAXONOMY . '_columns', array( __CLASS__, 'term_columns' ) );
		add_filter( 'manage_' . self::TAXONOMY . '_custom_column', array( __CLASS__, 'term_column_content' ), 10, 3 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_color_picker' ) );

		// Anything that changes who is listed, or their colour, empties the per-request caches.
		$changes = array(
			'save_post_' . self::POST_TYPE,
			'deleted_post',
			'set_object_terms',
			'edited_term',
			'delete_term',
			'added_post_meta',
			'updated_post_meta',
			'deleted_post_meta',
			'updated_term_meta',
			'deleted_term_meta',
		);
		foreach ( $changes as $hook ) {
			add_action( $hook, array( __CLASS__, 'flush' ) );
		}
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
		$role       = get_post_meta( $post->ID, self::META_ROLE, true );
		$url        = get_post_meta( $post->ID, self::META_URL, true );
		$calendars  = Duty_Sched_Calendars::all();
		$chosen     = self::calendar_ids( $post->ID );
		$terms      = Duty_Sched_Settings::get( 'enable_group' ) ? get_the_terms( $post->ID, self::TAXONOMY ) : array();
		$terms      = ( $terms && ! is_wp_error( $terms ) ) ? $terms : array();
		$color_term = (int) get_post_meta( $post->ID, self::META_COLOR_TERM, true );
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
			<tr>
				<th><label for="dutysched_url"><?php esc_html_e( 'Profile page', 'duty-schedule-board' ); ?></label></th>
				<td>
					<input type="url" id="dutysched_url" name="dutysched_url" class="regular-text code"
						value="<?php echo esc_attr( $url ); ?>" placeholder="https://">
					<p class="description">
						<?php esc_html_e( 'Optional. When set, the name on the site links to this page.', 'duty-schedule-board' ); ?>
					</p>
				</td>
			</tr>
			<?php if ( count( $terms ) > 1 ) : ?>
				<tr>
					<th><?php esc_html_e( 'Colour on the calendar', 'duty-schedule-board' ); ?></th>
					<td>
						<select name="dutysched_color_term">
							<?php foreach ( $terms as $term ) : ?>
								<option value="<?php echo esc_attr( $term->term_id ); ?>" <?php selected( $color_term, $term->term_id ); ?>>
									<?php echo esc_html( $term->name ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<p class="description">
							<?php
							printf(
								/* translators: %s: category label, e.g. "Category". */
								esc_html__( 'This person is in several %s. Choose which one gives the colour next to the name.', 'duty-schedule-board' ),
								esc_html( Duty_Sched_Settings::get( 'group_label' ) )
							);
							?>
						</p>
					</td>
				</tr>
			<?php endif; ?>
			<?php if ( count( $calendars ) > 1 ) : ?>
				<tr>
					<th><?php esc_html_e( 'Calendars', 'duty-schedule-board' ); ?></th>
					<td>
						<fieldset>
							<?php foreach ( $calendars as $cal ) : ?>
								<label style="margin-right:14px;">
									<input type="checkbox" name="dutysched_calendars[]" value="<?php echo esc_attr( $cal['id'] ); ?>"
										<?php checked( in_array( (int) $cal['id'], $chosen, true ) ); ?>>
									<?php echo esc_html( $cal['name'] ); ?>
								</label>
							<?php endforeach; ?>
							<input type="hidden" name="dutysched_calendars_present" value="1">
						</fieldset>
						<p class="description">
							<?php esc_html_e( 'Only offer this person on the ticked calendars. Leave everything unticked to offer them everywhere.', 'duty-schedule-board' ); ?>
						</p>
					</td>
				</tr>
			<?php endif; ?>
			<tr>
				<th><?php esc_html_e( 'Own hours', 'duty-schedule-board' ); ?></th>
				<td>
					<details class="dsb-staff-hours"<?php echo self::has_hours( $post->ID ) ? ' open' : ''; ?>>
						<summary><?php esc_html_e( 'Only when this person\'s hours differ from the calendar\'s (Weekdays screen)', 'duty-schedule-board' ); ?></summary>
						<?php foreach ( $calendars as $cal ) : ?>
							<?php
							$cal_id = (int) $cal['id'];
							$hours  = self::all_hours( $post->ID, $cal_id );
							$shown  = empty( $chosen ) || in_array( $cal_id, $chosen, true );
							?>
							<div class="dsb-staff-hours__cal" data-dsb-cal="<?php echo esc_attr( $cal_id ); ?>"<?php echo $shown ? '' : ' hidden'; ?>>
								<?php if ( count( $calendars ) > 1 ) : ?>
									<h4 class="dsb-staff-hours__name"><?php echo esc_html( $cal['name'] ); ?></h4>
								<?php endif; ?>
								<table class="dsb-staff-hours__table">
									<thead>
										<tr>
											<th></th>
											<?php foreach ( Duty_Sched_Data::periods() as $period ) : ?>
												<th scope="col"><?php echo esc_html( Duty_Sched_Data::period_label( $period ) ); ?></th>
											<?php endforeach; ?>
										</tr>
									</thead>
									<tbody>
										<?php foreach ( Duty_Sched_Data::weekday_names() as $dow => $day_name ) : ?>
											<tr>
												<th scope="row"><?php echo esc_html( $day_name ); ?></th>
												<?php foreach ( Duty_Sched_Data::periods() as $period ) : ?>
													<td>
														<input type="text" maxlength="40" class="dsb-staff-hours__input"
															name="dutysched_hours[<?php echo esc_attr( $cal_id ); ?>][<?php echo esc_attr( $dow ); ?>][<?php echo esc_attr( $period ); ?>]"
															value="<?php echo esc_attr( $hours[ $dow ][ $period ] ); ?>"
															aria-label="<?php echo esc_attr( trim( ( count( $calendars ) > 1 ? $cal['name'] . ' ' : '' ) . $day_name . ' ' . Duty_Sched_Data::period_label( $period ) ) ); ?>">
													</td>
												<?php endforeach; ?>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
							</div>
						<?php endforeach; ?>
						<input type="hidden" name="dutysched_hours_present" value="1">
						<p class="description">
							<?php esc_html_e( 'Shown under the name on the days this person is on, e.g. "16:30–19:30". Leave empty to show nothing (the calendar\'s hours apply).', 'duty-schedule-board' ); ?>
						</p>
					</details>
					<?php if ( count( $calendars ) > 1 ) : ?>
						<script>
						/* Show the hours of the calendars ticked above (all when none is ticked). */
						( function () {
							var boxes = document.querySelectorAll( 'input[name="dutysched_calendars[]"]' );
							function sync() {
								var ticked = [];
								boxes.forEach( function ( box ) {
									if ( box.checked ) {
										ticked.push( box.value );
									}
								} );
								document.querySelectorAll( '.dsb-staff-hours__cal' ).forEach( function ( el ) {
									el.hidden = ticked.length > 0 && ticked.indexOf( el.getAttribute( 'data-dsb-cal' ) ) < 0;
								} );
							}
							boxes.forEach( function ( box ) {
								box.addEventListener( 'change', sync );
							} );
						}() );
						</script>
					<?php endif; ?>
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

		if ( isset( $_POST['dutysched_url'] ) ) {
			$url = esc_url_raw( trim( (string) wp_unslash( $_POST['dutysched_url'] ) ) );
			if ( '' === $url ) {
				delete_post_meta( $post_id, self::META_URL );
			} else {
				update_post_meta( $post_id, self::META_URL, $url );
			}
		}

		if ( isset( $_POST['dutysched_color_term'] ) ) {
			update_post_meta( $post_id, self::META_COLOR_TERM, absint( wp_unslash( $_POST['dutysched_color_term'] ) ) );
		}

		if ( isset( $_POST['dutysched_hours_present'] ) ) {
			$sent  = isset( $_POST['dutysched_hours'] ) && is_array( $_POST['dutysched_hours'] ) ? wp_unslash( $_POST['dutysched_hours'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned by clean_hours().
			$saved = array();
			foreach ( Duty_Sched_Calendars::all() as $cal ) {
				$cal_id = (int) $cal['id'];
				$hours  = self::clean_hours( isset( $sent[ $cal_id ] ) ? $sent[ $cal_id ] : array() );
				// Slots of the other slot mode are not on the form: keep them.
				foreach ( self::all_hours( $post_id, $cal_id ) as $dow => $day ) {
					foreach ( $day as $period => $value ) {
						if ( ! in_array( $period, Duty_Sched_Data::periods(), true ) ) {
							$hours[ $dow ][ $period ] = $value;
						}
					}
				}
				if ( ! self::hours_empty( $hours ) ) {
					$saved[ $cal_id ] = $hours;
				}
			}
			if ( empty( $saved ) ) {
				delete_post_meta( $post_id, self::META_HOURS );
			} else {
				update_post_meta( $post_id, self::META_HOURS, $saved );
			}
		}

		if ( isset( $_POST['dutysched_calendars_present'] ) ) {
			$ids = isset( $_POST['dutysched_calendars'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['dutysched_calendars'] ) ) : array();
			$ids = array_values( array_filter( array_unique( $ids ), array( 'Duty_Sched_Calendars', 'get' ) ) );

			if ( empty( $ids ) || count( $ids ) === Duty_Sched_Calendars::count() ) {
				delete_post_meta( $post_id, self::META_CALENDARS );
			} else {
				update_post_meta( $post_id, self::META_CALENDARS, $ids );
			}
		}
	}

	/**
	 * Colour picker on the category screens (and the staff list).
	 *
	 * @param string $hook_suffix Current screen hook.
	 */
	public static function enqueue_color_picker( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, array( 'edit-tags.php', 'term.php' ), true ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || self::TAXONOMY !== $screen->taxonomy ) {
			return;
		}
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'wp-color-picker' );
		wp_add_inline_script( 'wp-color-picker', 'jQuery(function($){ $(".dutysched-color").wpColorPicker(); $(document).ajaxComplete(function(){ $(".dutysched-color").not(".wp-color-picker").wpColorPicker(); }); });' );
	}

	/**
	 * Colour field on "add category".
	 */
	public static function term_color_field_add() {
		?>
		<div class="form-field">
			<label for="dutysched_color"><?php esc_html_e( 'Colour', 'duty-schedule-board' ); ?></label>
			<input type="text" id="dutysched_color" name="dutysched_color" class="dutysched-color" value="">
			<p><?php echo esc_html( self::color_help() ); ?></p>
		</div>
		<?php
	}

	/**
	 * Colour field on "edit category".
	 *
	 * @param WP_Term $term Term.
	 */
	public static function term_color_field_edit( $term ) {
		?>
		<tr class="form-field">
			<th scope="row"><label for="dutysched_color"><?php esc_html_e( 'Colour', 'duty-schedule-board' ); ?></label></th>
			<td>
				<input type="text" id="dutysched_color" name="dutysched_color" class="dutysched-color" value="<?php echo esc_attr( self::term_color( $term->term_id ) ); ?>">
				<p class="description"><?php echo esc_html( self::color_help() ); ?></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Help text under the colour field.
	 *
	 * @return string
	 */
	private static function color_help() {
		return __( 'Marks the names of people in this category, on the site and in the editor (bubble or band: see the settings). Leave empty for no colour.', 'duty-schedule-board' );
	}

	/**
	 * Save the colour of a category.
	 *
	 * @param int $term_id Term ID.
	 */
	public static function save_term_color( $term_id ) {
		if ( ! isset( $_POST['dutysched_color'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- core verifies the term form.
			return;
		}
		$color = sanitize_hex_color( trim( (string) wp_unslash( $_POST['dutysched_color'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( $color ) {
			update_term_meta( $term_id, self::TERM_COLOR, $color );
		} else {
			delete_term_meta( $term_id, self::TERM_COLOR );
		}
	}

	/**
	 * Colour of a category.
	 *
	 * @param int $term_id Term ID.
	 * @return string #rrggbb or ''.
	 */
	public static function term_color( $term_id ) {
		$color = sanitize_hex_color( (string) get_term_meta( (int) $term_id, self::TERM_COLOR, true ) );
		return $color ? $color : '';
	}

	/**
	 * Colour column in the category list.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function term_columns( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'name' === $key ) {
				$out['dutysched_color'] = __( 'Colour', 'duty-schedule-board' );
			}
		}
		return $out;
	}

	/**
	 * Colour column content.
	 *
	 * @param string $content Column content.
	 * @param string $column  Column key.
	 * @param int    $term_id Term ID.
	 * @return string
	 */
	public static function term_column_content( $content, $column, $term_id ) {
		if ( 'dutysched_color' !== $column ) {
			return $content;
		}
		$color = self::term_color( $term_id );
		if ( '' === $color ) {
			return '—';
		}
		return '<span style="display:inline-block;width:14px;height:14px;vertical-align:middle;border-radius:3px;background:' . esc_attr( $color ) . ';"></span> <code>' . esc_html( $color ) . '</code>';
	}

	/**
	 * The category that colours a person, and its colour.
	 *
	 * @param int $staff_id Post ID.
	 * @return array|null array( 'term_id', 'name', 'slug', 'color' ) or null when none / no colour.
	 */
	public static function color_group( $staff_id ) {
		$staff_id = (int) $staff_id;
		if ( array_key_exists( $staff_id, self::$color_cache ) ) {
			return self::$color_cache[ $staff_id ];
		}

		self::$color_cache[ $staff_id ] = null;

		if ( ! Duty_Sched_Settings::get( 'enable_group' ) ) {
			return null;
		}

		$terms = get_the_terms( $staff_id, self::TAXONOMY );
		if ( ! $terms || is_wp_error( $terms ) ) {
			return null;
		}

		// The category picked on the person's screen, otherwise the first one with a colour.
		$chosen = (int) get_post_meta( $staff_id, self::META_COLOR_TERM, true );
		$term   = null;
		foreach ( $terms as $t ) {
			if ( $t->term_id === $chosen ) {
				$term = $t;
				break;
			}
			if ( ! $term && '' !== self::term_color( $t->term_id ) ) {
				$term = $t;
			}
		}

		$color = $term ? self::term_color( $term->term_id ) : '';
		if ( '' === $color ) {
			return null;
		}

		self::$color_cache[ $staff_id ] = array(
			'term_id' => (int) $term->term_id,
			'name'    => $term->name,
			'slug'    => $term->slug,
			'color'   => $color,
		);

		return self::$color_cache[ $staff_id ];
	}

	/**
	 * A person's own hours on one calendar, weekday and slot ('' when none).
	 *
	 * @param int    $staff_id Post ID.
	 * @param int    $cal_id   Calendar ID.
	 * @param int    $dow      0 = Sunday.
	 * @param string $period   am|pm|all.
	 * @return string
	 */
	public static function hours( $staff_id, $cal_id, $dow, $period ) {
		$hours = self::all_hours( $staff_id, $cal_id );
		return isset( $hours[ (int) $dow ][ $period ] ) ? $hours[ (int) $dow ][ $period ] : '';
	}

	/**
	 * A person's own hours on one calendar, every weekday and slot.
	 *
	 * @param int $staff_id Post ID.
	 * @param int $cal_id   Calendar ID.
	 * @return array 0..6 => array( am, pm, all )
	 */
	public static function all_hours( $staff_id, $cal_id ) {
		$stored = self::stored_hours( $staff_id );
		return self::clean_hours( isset( $stored[ (int) $cal_id ] ) ? $stored[ (int) $cal_id ] : array() );
	}

	/**
	 * The saved hours, calendar ID => weekday => slot.
	 *
	 * Hours saved before they were split by calendar (one table for the
	 * person) count for every calendar until the person is saved again.
	 *
	 * @param int $staff_id Post ID.
	 * @return array
	 */
	private static function stored_hours( $staff_id ) {
		$stored = get_post_meta( (int) $staff_id, self::META_HOURS, true );
		if ( ! is_array( $stored ) ) {
			return array();
		}
		foreach ( $stored as $table ) {
			if ( is_array( $table ) && array_intersect_key( $table, array_flip( Duty_Sched_Data::ALL_PERIODS ) ) ) {
				return array_fill_keys( array_keys( Duty_Sched_Calendars::all() ), $stored );
			}
		}
		return $stored;
	}

	/**
	 * Whether a person has any hours of their own, on any calendar.
	 *
	 * @param int $staff_id Post ID.
	 * @return bool
	 */
	private static function has_hours( $staff_id ) {
		foreach ( array_keys( self::stored_hours( $staff_id ) ) as $cal_id ) {
			if ( ! self::hours_empty( self::all_hours( $staff_id, $cal_id ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Drop the hours kept for a deleted calendar, so a new calendar that
	 * gets the same ID starts empty.
	 *
	 * @param int $cal_id Calendar ID.
	 */
	public static function forget_calendar( $cal_id ) {
		$ids = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => self::META_HOURS, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- only on calendar deletion.
			)
		);
		foreach ( $ids as $id ) {
			$stored = self::stored_hours( $id );
			unset( $stored[ (int) $cal_id ] );
			if ( empty( $stored ) ) {
				delete_post_meta( $id, self::META_HOURS );
			} else {
				update_post_meta( $id, self::META_HOURS, $stored );
			}
		}
	}

	/**
	 * Every weekday and slot present, as short plain text.
	 *
	 * @param mixed $hours Raw value.
	 * @return array
	 */
	private static function clean_hours( $hours ) {
		$hours = is_array( $hours ) ? $hours : array();
		$out   = array();
		for ( $dow = 0; $dow <= 6; $dow++ ) {
			foreach ( Duty_Sched_Data::ALL_PERIODS as $period ) {
				$day                    = isset( $hours[ $dow ] ) && is_array( $hours[ $dow ] ) ? $hours[ $dow ] : array();
				$out[ $dow ][ $period ] = Duty_Sched_Data::short_text( isset( $day[ $period ] ) ? $day[ $period ] : '', 40 );
			}
		}
		return $out;
	}

	/**
	 * Whether no weekday has any hours.
	 *
	 * @param array $hours Result of clean_hours().
	 * @return bool
	 */
	private static function hours_empty( $hours ) {
		foreach ( $hours as $day ) {
			if ( '' !== implode( '', $day ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Profile page URL of a person.
	 *
	 * @param int $staff_id Post ID.
	 * @return string
	 */
	public static function profile_url( $staff_id ) {
		return esc_url_raw( (string) get_post_meta( (int) $staff_id, self::META_URL, true ) );
	}

	/**
	 * Calendars a person is limited to.
	 *
	 * @param int $staff_id Post ID.
	 * @return int[] Empty = every calendar.
	 */
	public static function calendar_ids( $staff_id ) {
		$ids = get_post_meta( $staff_id, self::META_CALENDARS, true );
		$ids = is_array( $ids ) ? array_map( 'intval', $ids ) : array();

		// Calendars deleted since then no longer count.
		return array_values( array_filter( $ids, array( 'Duty_Sched_Calendars', 'get' ) ) );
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

		if ( Duty_Sched_Calendars::count() > 1 ) {
			$out['dutysched_calendars'] = __( 'Calendars', 'duty-schedule-board' );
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
			case 'dutysched_calendars':
				$ids = self::calendar_ids( $post_id );
				if ( empty( $ids ) ) {
					esc_html_e( 'All', 'duty-schedule-board' );
				} else {
					$names = array();
					foreach ( $ids as $id ) {
						$cal     = Duty_Sched_Calendars::get( $id );
						$names[] = $cal['name'];
					}
					echo esc_html( implode( ', ', $names ) );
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
		if ( null !== self::$all_cache ) {
			return self::$all_cache;
		}

		self::$all_cache = get_posts(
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

		return self::$all_cache;
	}

	/**
	 * Forget the per-request list (after adding or removing people).
	 */
	public static function flush() {
		self::$all_cache   = null;
		self::$color_cache = array();
	}

	/**
	 * Published staff offered on one calendar.
	 *
	 * @param int $calendar_id Calendar ID.
	 * @return WP_Post[]
	 */
	public static function get_for_calendar( $calendar_id ) {
		$calendar_id = (int) $calendar_id;

		return array_values(
			array_filter(
				self::get_all(),
				function ( $post ) use ( $calendar_id ) {
					$ids = Duty_Sched_Staff::calendar_ids( $post->ID );
					return empty( $ids ) || in_array( $calendar_id, $ids, true );
				}
			)
		);
	}

	/**
	 * IDs in the staff order (the Order field, then name), so the same
	 * people always come in the same order — whoever entered them first.
	 * IDs that are not published staff go last.
	 *
	 * @param int[] $ids Post IDs.
	 * @return int[]
	 */
	public static function sort_ids( $ids ) {
		$rank = array();
		foreach ( self::get_all() as $i => $post ) {
			$rank[ (int) $post->ID ] = $i;
		}
		$ids = array_map( 'intval', (array) $ids );
		usort(
			$ids,
			function ( $a, $b ) use ( $rank ) {
				$ra = isset( $rank[ $a ] ) ? $rank[ $a ] : PHP_INT_MAX;
				$rb = isset( $rank[ $b ] ) ? $rank[ $b ] : PHP_INT_MAX;
				return $ra === $rb ? $a - $b : ( $ra < $rb ? -1 : 1 );
			}
		);
		return $ids;
	}

	/**
	 * Keep only IDs of published staff, order preserved.
	 *
	 * @param int[] $ids Post IDs.
	 * @return int[]
	 */
	public static function filter_existing( $ids ) {
		$published = array();
		foreach ( self::get_all() as $post ) {
			$published[ (int) $post->ID ] = true;
		}

		$out = array();
		foreach ( (array) $ids as $id ) {
			$id = (int) $id;
			if ( isset( $published[ $id ] ) && ! in_array( $id, $out, true ) ) {
				$out[] = $id;
			}
		}

		return $out;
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
