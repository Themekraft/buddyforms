<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Replacement for filter_var( $value, FILTER_SANITIZE_STRING ), deprecated since PHP 8.1.
 *
 * Removes NUL bytes and tags, and encodes single and double quotes unless $encode_quotes is false
 * (FILTER_FLAG_NO_ENCODE_QUOTES). Gives the same result as the filter for any value without "<";
 * with "<" it still removes every tag.
 *
 * @since 2.10.9
 *
 * @param mixed $value         The value to sanitize.
 * @param bool  $encode_quotes Encode ' and " as &#39; and &#34;.
 *
 * @return string|false The sanitized string, or false for arrays and objects, like the filter.
 */
function buddyforms_sanitize_string( $value, $encode_quotes = true ) {
	if ( is_array( $value ) || is_object( $value ) ) {
		return false;
	}
	$value = preg_replace( '/\x00|<[^>]*>?/', '', (string) $value );
	if ( $encode_quotes ) {
		$value = str_replace( array( "'", '"' ), array( '&#39;', '&#34;' ), $value );
	}

	return $value;
}

/**
 * Add the forms to the admin bar
 *
 * @package BuddyForms
 * @since 0.3 beta
 */
add_action( 'wp_before_admin_bar_render', 'buddyforms_wp_before_admin_bar_render', 1, 2 );
function buddyforms_wp_before_admin_bar_render() {
	global $wp_admin_bar, $buddyforms;

	if ( ! $buddyforms ) {
		return;
	}

	foreach ( $buddyforms as $key => $buddyform ) {

		if ( ! isset( $buddyform['post_type'] ) || $buddyform['post_type'] == 'none' ) {
			continue;
		}

		if ( isset( $buddyform['admin_bar'][0] ) && $buddyform['post_type'] != 'none' && ! empty( $buddyform['attached_page'] ) ) {

			if ( current_user_can( 'buddyforms_' . $key . '_create' ) ) {
				$permalink = get_permalink( $buddyform['attached_page'] );
				$wp_admin_bar->add_menu(
					array(
						'parent' => 'my-account',
						'id'     => 'my-account-' . $buddyform['slug'],
						'title'  => $buddyform['name'],
						'href'   => $permalink,
					)
				);
				$wp_admin_bar->add_menu(
					array(
						'parent' => 'my-account-' . $buddyform['slug'],
						'id'     => 'my-account-' . $buddyform['slug'] . '-view',
						'title'  => __( 'View my ', 'buddyforms' ) . $buddyform['name'],
						'href'   => $permalink . '/view/' . $buddyform['slug'] . '/',
					)
				);
				$wp_admin_bar->add_menu(
					array(
						'parent' => 'my-account-' . $buddyform['slug'],
						'id'     => 'my-account-' . $buddyform['slug'] . '-new',
						'title'  => __( 'New ', 'buddyforms' ) . $buddyform['singular_name'],
						'href'   => $permalink . 'create/' . $buddyform['slug'] . '/',
					)
				);
			}
		}
	}
}

/**
 * Create the buddyforms post status array.
 * Other Plugins use the filter buddyforms_get_post_status_array to add there post status to the options array
 *
 * @return array
 */
function buddyforms_get_post_status_array() {

	$status_array = array(
		'publish' => __( 'Publish', 'buddyforms' ),
		'pending' => __( 'Pending Review', 'buddyforms' ),
		'draft'   => __( 'Draft', 'buddyforms' ),
		'future'  => __( 'Schedule', 'buddyforms' ),
		'private' => __( 'Privately Publish', 'buddyforms' ),
		'trash'   => __( 'Trash', 'buddyforms' ),
	);

	return apply_filters( 'buddyforms_get_post_status_array', $status_array );
}

/**
 * Restricting users to view only media library items they upload.
 *
 * @package BuddyForms
 * @since 0.5 beta
 */
add_action( 'pre_get_posts', 'buddyforms_restrict_media_library' );
/**
 * @param $wp_query_obj
 */
function buddyforms_restrict_media_library( $wp_query_obj ) {
	global $current_user, $pagenow;

	if ( is_super_admin( $current_user->ID ) ) {
		return;
	}

	if ( ! is_a( $current_user, 'WP_User' ) ) {
		return;
	}

	if ( 'admin-ajax.php' != $pagenow || $_REQUEST['action'] != 'query-attachments' ) {
		return;
	}

	if ( ! current_user_can( 'manage_media_library' ) ) {
		$wp_query_obj->set( 'author', $current_user->ID );
	}

	return;
}

/**
 * Check if a subscriber have the needed rights to upload images and add this capabilities if needed.
 *
 * @package BuddyForms
 * @since 0.5 beta
 */
add_action( 'init', 'buddyforms_allow_subscriber_uploads' );
function buddyforms_allow_subscriber_uploads() {
	if ( current_user_can( 'subscriber' ) && ! current_user_can( 'upload_files' ) ) {
		$role = get_role( 'subscriber' );
		if ( ! empty( $role ) ) {
			$role->add_cap( 'upload_files' );
		}
	}
}

/**
 * Get the BuddyForms template directory.
 *
 * @return string
 * @since 0.1 beta
 *
 * @uses apply_filters()
 * @package BuddyForms
 */
function buddyforms_get_template_directory() {
	return apply_filters( 'buddyforms_get_template_directory', constant( 'BUDDYFORMS_TEMPLATE_PATH' ) );
}

/**
 * Locate a template
 *
 * @param $slug
 *
 * @param $form_slug
 *
 * @package BuddyForms
 * @since 0.1 beta
 *
 * @since 2.3.1
 */
function buddyforms_locate_template( $slug, $form_slug = '' ) {
	global $buddyforms, $bp, $the_lp_query, $current_user, $post_id;

	// Template slugs are plain file names; anything else could include files outside the templates folder.
	if ( ! is_string( $slug ) || ! preg_match( '/^[A-Za-z0-9_-]+$/', $slug ) ) {
		return;
	}

	// Backward compatibility @sinde 2.3.3.
	if ( empty( $form_slug ) ) {
		global $form_slug;
	}

	// Get the current user so its not needed in the templates
	$current_user = wp_get_current_user();

	// create the plugin template path
	$template_path = BUDDYFORMS_TEMPLATE_PATH . 'buddyforms/' . $slug . '.php';

	/**
	 * Extend the template from 3rd party plugins
	 *
	 * @since 2.5.9
	 */
	$template_path = apply_filters( 'buddyforms_locate_template', $template_path, $slug, $form_slug );

	// Check if template exist in the child or parent theme and use this path if available
	if ( $template_file = locate_template( "buddyforms/{$slug}.php", false, false ) ) {
		$template_path = $template_file;
	}
	$empty_post_message = __( 'There were no posts found. Create your first post now! ', 'buddyforms' );
	if ( ! empty( $form_slug ) ) {
		if ( ! empty( $buddyforms[ $form_slug ]['empty_submit_list_message_text'] ) ) {
			$empty_post_message = do_shortcode( $buddyforms[ $form_slug ]['empty_submit_list_message_text'] );
		} else {
			$empty_post_message = do_shortcode( buddyforms_default_message_on_empty_submission_list() );
		}
	}

	// Do the include
	include $template_path;

}

/**
 * Retrieves the post excerpt.
 *
 * @param int|WP_Post $post Optional. Post ID or WP_Post object. Default is global $post.
 *
 * @return string Post excerpt.
 * @since 2.5.17
 */
function buddyforms_get_the_excerpt( $post = null ) {
	$post = get_post( $post );
	if ( empty( $post ) ) {
		return '';
	}

	if ( post_password_required( $post ) ) {
		return __( 'There is no excerpt because this is a protected post.', 'buddyforms' );
	}

	return apply_filters( 'buddyforms_get_the_excerpt', $post->post_excerpt, $post );
}

function buddyforms_granted_list_posts_style() {
	return apply_filters( 'buddyforms_granted_list_post_style', array( 'list', 'table' ) );
}

// Display the WordPress Login Form
function buddyforms_wp_login_form( $hide = false, $form_slug = 'none' ) {
	// Get The Login Form
	$form = buddyforms_get_wp_login_form(
		$form_slug,
		'',
		array(
			'caller'       => 'template',
			'redirect_url' => esc_url_raw( $_SERVER['REQUEST_URI'] ),
		),
		$hide
	);
	echo wp_kses( $form, buddyforms_wp_kses_allowed_atts() );
}

/**
 * Create the BuddyForms Login Form
 *
 * @param string $form_slug
 * @param string $title
 * @param array  $args
 *
 * @param bool   $hide
 *
 * @return string|boolean
 */
function buddyforms_get_wp_login_form( $form_slug = 'none', $title = '', $args = array(), $hide = false ) {
	global $buddyforms, $wp;

	if ( is_admin() ) {
		return false;
	}

	$caller = $redirect_url = $label_username = $label_password = $label_remember = $label_log_in = '';

	extract(
		shortcode_atts(
			array(
				'caller'         => 'direct',
				'redirect_url'   => home_url(),
				'label_username' => __( 'Username or Email Address', 'buddyforms' ),
				'label_password' => __( 'Password', 'buddyforms' ),
				'label_remember' => __( 'Remember Me', 'buddyforms' ),
				'label_log_in'   => __( 'Log In', 'buddyforms' ),
			),
			$args
		)
	);

	if ( empty( $title ) ) {
		$title = __( 'You need to be logged in to view this page', 'buddyforms' );
	}

	$hide_style    = ( $hide ) ? 'style="display:none"' : '';
	$wp_login_form = '<div class="bf-show-login-form" ' . $hide_style . '>';
	// include own login basic style
	ob_start();
	require BUDDYFORMS_INCLUDES_PATH . 'resources/pfbc/Style/LoginStyle.php';
	$style = ob_get_clean();
	if ( ! empty( $style ) ) {
		$style = buddyforms_minify_css( $style );
		file_put_contents( dirname( BUDDYFORMS_INCLUDES_PATH ) . '/assets/css/bf-wp-login-form.css', $style );
		$login_form_css_url = BUDDYFORMS_ASSETS . 'css/bf-wp-login-form.css';
		wp_register_style( 'bf-wp-login-form-css', $login_form_css_url );
		wp_enqueue_style( 'bf-wp-login-form-css' );
	}

	// The title is plain text, it can come from a shortcode or block attribute.
	$wp_login_form .= '<h3>' . esc_html( $title ) . '</h3>';

	if ( isset( $_GET['bf_login_error_redirect'] ) ) {

		// Remove query strings form URL.
		wp_add_inline_script( 'bf-wp-login-form-css', 'window.history.replaceState(null, null, window.location.pathname);', 'after' );

		$wp_login_form .= '<div class="bf-login-error">';
		foreach ( $_GET as $key => $value ) {
			if ( strpos( $key, 'error_msg_' ) !== false && is_string( $value ) ) {
				// The messages come from the URL, so they are printed as plain text.
				$error          = str_replace( 'Error: ', '<strong>Error: </strong>', esc_html( wp_unslash( $value ) ) );
				$wp_login_form .= $error . '<br />';
			}
		}

		$wp_login_form .= '</div>';
	}

	if ( empty( $redirect_url ) ) {
		$redirect_url = home_url();
	}

	$login_settings = apply_filters(
		'buddyforms_loggin_settings',
		array(
			'echo'           => false,
			'form_id'        => 'bf_loginform',
			'redirect'       => $redirect_url,
			'id_username'    => 'bf_user_name',
			'id_password'    => 'bf_user_pass',
			'label_username' => $label_username,
			'label_password' => $label_password,
			'label_remember' => $label_remember,
			'label_log_in'   => $label_log_in,
		)
	);

	$wp_login_form .= wp_login_form( $login_settings );

	if ( $form_slug !== 'none' ) {
		$wp_login_form = str_replace( '</form>', '<input type="hidden" name="form_slug" value="' . esc_attr( $form_slug ) . '"></form>', $wp_login_form );
	}

	$wp_login_form = str_replace( '</form>', '<input type="hidden" name="caller" value="' . esc_attr( $caller ) . '"></form>', $wp_login_form );

	if ( isset( $wp->request ) ) {
		$wp_login_form = str_replace( '</form>', '<input type="hidden" name="login_error_redirect" value="' . esc_attr( $wp->request ) . '"></form>', $wp_login_form );
	}

	if ( buddyforms_login_form_uses_registration_form( $form_slug ) ) {
		$reg_form_slug = $buddyforms[ $form_slug ]['logged_in_only_reg_form'];

		set_query_var( 'bf_form_slug', $reg_form_slug );

		$wp_login_form = do_shortcode( '[bf form_slug="' . $reg_form_slug . '"]' );
	}
	$wp_login_form .= '</div>';

	$wp_login_form = apply_filters( 'buddyforms_wp_login_form', $wp_login_form );

	return $wp_login_form;
}

/**
 * Whether the login form of this form is replaced by the registration form chosen in its
 * "logged in only" settings.
 *
 * @param string $form_slug
 *
 * @return bool
 */
function buddyforms_login_form_uses_registration_form( $form_slug ) {
	global $buddyforms;

	if ( empty( $form_slug ) || 'none' === $form_slug || ! isset( $buddyforms[ $form_slug ] ) ) {
		return false;
	}

	$form = $buddyforms[ $form_slug ];

	return isset( $form['public_submit'], $form['logged_in_only_reg_form'] )
		&& 'registration_form' === $form['public_submit']
		&& ! empty( $form['logged_in_only_reg_form'] )
		&& 'none' !== $form['logged_in_only_reg_form'];
}

function buddyforms_wp_login_errors_redirect( $errors ) {
	global $pagenow;

	if ( empty( $_POST['login_error_redirect'] ) ) {
		return $errors;
	}

	if ( isset( $_GET['action'] ) && $_GET['action'] === 'logout' ) {
		return $errors;
	}

	if ( isset( $_GET['action'] ) && $_GET['action'] === 'switch_to_user' ) {
		return $errors;
	}

	if ( isset( $_GET['action'] ) && $_GET['action'] === 'switch_to_olduser' ) {
		return $errors;
	}

	if ( $pagenow !== 'wp-login.php' || $_SERVER['REQUEST_METHOD'] !== 'POST' ) {
		return $errors;
	}

	$login_page         = sanitize_text_field( wp_unslash( $_POST['login_error_redirect'] ) );
	$new_login_page_url = home_url( $login_page ) . '?bf_login_error_redirect=1&';
	$errors             = $errors->get_error_messages();

	for ( $i = 0; $i < count( $errors ); $i++ ) {

		$new_login_page_url .= 'error_msg_' . $i . '=' . wp_strip_all_tags( $errors[ $i ] );

		// Isn't last iteration?
		if ( $i !== ( count( $errors ) - 1 ) ) {
			$new_login_page_url .= '&';
		}
	}

	wp_redirect( esc_url_raw( $new_login_page_url ) );
	exit;
}

add_filter( 'wp_login_errors', 'buddyforms_wp_login_errors_redirect' );

/**
 * since 2.5.13
 * author @gfirem
 *
 * @param $wp_register_url
 *
 * @return string
 */
function buddyforms_register_url( $wp_register_url ) {
	$buddyforms_registration_page = get_option( 'buddyforms_registration_page' );
	if ( $buddyforms_registration_page != 'none' ) {
		$new_url = get_permalink( $buddyforms_registration_page );
		if ( ! empty( $new_url ) ) {
			return $new_url;
		}
	}

	return $wp_register_url;
}

add_filter( 'register_url', 'buddyforms_register_url' );

add_filter( 'login_form_bottom', 'buddyforms_register_link', 10, 2 );
function buddyforms_register_link( $wp_login_form, $args ) {

	if ( $args['form_id'] !== 'bf_loginform' ) {
		return $wp_login_form;
	}

	$buddyforms_registration_page = get_option( 'buddyforms_registration_page' );
	if ( $buddyforms_registration_page != 'none' ) {
		$permalink = get_permalink( $buddyforms_registration_page );
	} else {
		$permalink = site_url( '/wp-login.php?action=register&redirect_to=' . get_permalink() );
	}

	// new login page
	$wp_login_form .= '<span class="buddyforms-register"><a href="' . $permalink . '">' . __( 'Register', 'buddyforms' ) . '</a></span> &nbsp;';

	return $wp_login_form;
}


add_action( 'login_form_bottom', 'buddyforms_add_lost_password_link', 10, 2 );
function buddyforms_add_lost_password_link( $wp_login_form, $args ) {

	if ( $args['form_id'] !== 'bf_loginform' ) {
		return $wp_login_form;
	}

	$lost_password_url = apply_filters( 'buddyforms_lost_password_url', wp_lostpassword_url() );
	$wp_login_form    .= '<a href="' . esc_url( $lost_password_url ) . '">' . __( 'Lost Password?', 'buddyforms' ) . '</a> ';

	return $wp_login_form;
}


// Helper Function to get the Get the REQUEST_URI Vars
/**
 * @param $name
 *
 * @return int
 */
function buddyforms_get_url_var( $name ) {
	$strURL  = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );
	$arrVals = explode( '/', $strURL );
	$found   = 0;
	foreach ( $arrVals as $index => $value ) {
		if ( $value == $name ) {
			$found = $index;
		}
	}
	$place = $found + 1;

	return ( $found == 0 ) ? 1 : $arrVals[ $place ];
}


/**
 * Queue some JavaScript code to be output in the footer.
 *
 * @param string $code
 */
function buddyforms_enqueue_js( $code ) {
	global $wc_queued_js;

	if ( empty( $wc_queued_js ) ) {
		$wc_queued_js = '';
	}

	$wc_queued_js .= "\n" . $code . "\n";
}


/**
 * Display edit post link for post.
 *
 * @param string $text Optional. Anchor text.
 * @param string $before Optional. Display before edit link.
 * @param string $after Optional. Display after edit link.
 * @param int    $id Optional. Post ID.
 *
 * @param bool   $echo
 *
 * @return string|void
 * @since 2.3.1
 *
 * @since 1.0.0
 */
function buddyforms_edit_post_link( $text = null, $before = '', $after = '', $id = 0, $echo = true ) {
	if ( ! $post = get_post( $id ) ) {
		return;
	}

	if ( ! $url = buddyforms_get_edit_post_link( $post->ID ) ) {
		return;
	}

	if ( null === $text ) {
		$text = __( 'Edit This', 'buddyforms' );
	}

	$link = '<a title="' . __( 'Edit', 'buddyforms' ) . '" class="post-edit-link" href="' . $url . '"><span aria-label="' . __( 'Edit', 'buddyforms' ) . '" class="dashicons dashicons-edit"> </span></a>';

	/**
	 * Filter the post edit link anchor tag.
	 *
	 * @param string $link Anchor tag for the edit link.
	 * @param int $post_id Post ID.
	 * @param string $text Anchor text.
	 *
	 * @since 2.3.0
	 */
	$result = $before . apply_filters( 'edit_post_link', $link, $post->ID, $text ) . $after;

	if ( $echo ) {
		echo wp_kses( $result, buddyforms_wp_kses_allowed_atts() );
	} else {
		return $result;
	}
}

/**
 * @param $form_slug
 */
function buddyforms_post_entry_actions( $form_slug ) {
	if ( ! is_user_logged_in() ) {
		echo '';

		return;
	}
	if ( empty( $form_slug ) ) {
		echo '';

		return;
	}

	global $buddyforms, $post;

	if ( ! isset( $buddyforms[ $form_slug ] ) || empty( $buddyforms[ $form_slug ]['attached_page'] ) ) {
		echo '';

		return;
	}

	$attached_page = ! empty( $buddyforms[ $form_slug ]['attached_page'] ) ? $buddyforms[ $form_slug ]['attached_page'] : 'none';

	if ( $attached_page == 'none' ) {
		echo '';

		return;
	}

	?>
	<ul class="edit_links">
		<?php
		$is_author               = buddyforms_is_author( $post->ID );
		$user_can_all_submission = current_user_can( 'buddyforms_' . $form_slug . '_all' );
		if ( $is_author || $user_can_all_submission && ( isset( $buddyforms[ $form_slug ]['attached_page'] ) ) ) {

			$permalink = '';
			if ( ! empty( $buddyforms[ $form_slug ]['attached_page'] ) ) {
				$permalink = get_permalink( $buddyforms[ $form_slug ]['attached_page'] );
				$permalink = apply_filters( 'buddyforms_the_loop_edit_permalink', $permalink, $buddyforms[ $form_slug ]['attached_page'] );
			}
			if ( empty( $permalink ) ) {
				return;
			}

			if ( is_multisite() ) {
				if ( apply_filters( 'buddyforms_enable_multisite', false ) ) {
					if ( isset( $buddyforms[ $form_slug ]['blog_id'] ) ) {

						$current_site = get_current_site();
						$form_blog_id = $buddyforms[ $form_slug ]['blog_id'];

						if ( $current_site->blog_id != $form_blog_id ) {
							$form_site = get_blog_details( $form_blog_id, array( 'blog_id', 'blogname' ) );

							$permalink = str_replace( $form_site->path, $current_site->path, $permalink );
						}
					}
				}
			}

			ob_start();

			$post_form_slug = get_post_meta( $post->ID, '_bf_form_slug', true );

			if ( $post_form_slug ) {
				$form_slug = $post_form_slug;
			}

			$current_user_can_edit   = apply_filters( 'buddyforms_user_can_edit', current_user_can( 'buddyforms_' . $form_slug . '_edit' ), $form_slug, $post->ID );
			$current_user_can_all    = apply_filters( 'buddyforms_user_can_all', current_user_can( 'buddyforms_' . $form_slug . '_all' ), $form_slug, $post->ID );
			$current_user_can_delete = apply_filters( 'buddyforms_user_can_delete', current_user_can( 'buddyforms_' . $form_slug . '_delete' ), $form_slug, $post->ID );

			$current_user_can_create = apply_filters( 'buddyforms_user_can_create', current_user_can( 'buddyforms_' . $form_slug . '_create' ), $form_slug, $post->ID );
			$current_user_can_draft  = apply_filters( 'buddyforms_user_can_draft', current_user_can( 'buddyforms_' . $form_slug . '_draft' ), $form_slug, $post->ID );
			$current_post_is_draft   = $post->post_status == 'draft';
			$current_user_edit_draft = ( $current_user_can_create && ! $current_user_can_edit && $current_post_is_draft && $current_user_can_draft );

			if ( isset( $buddyforms[ $form_slug ]['form_type'] ) && $buddyforms[ $form_slug ]['form_type'] != 'contact' ) {
				if ( $current_user_can_edit || $current_user_can_all || $current_user_edit_draft ) {
					echo '<li>';
					if ( isset( $buddyforms[ $form_slug ]['edit_link'] ) && $buddyforms[ $form_slug ]['edit_link'] != 'none' ) {
						echo wp_kses(
							apply_filters( 'buddyforms_loop_edit_post_link', '<a title="' . esc_attr__( 'Edit', 'buddyforms' ) . '" id="' . get_the_ID() . '" class="bf_edit_post" href="' . $permalink . 'edit/' . $form_slug . '/' . get_the_ID() . '"><span aria-label="' . esc_attr__( 'Edit', 'buddyforms' ) . '" class="dashicons dashicons-edit"> </span> ' . esc_attr__( 'Edit', 'buddyforms' ) . '</a>', get_the_ID(), $form_slug ),
							buddyforms_wp_kses_allowed_atts()
						);
					} else {
						echo wp_kses(
							apply_filters( 'buddyforms_loop_edit_post_link', buddyforms_edit_post_link( '<span aria-label="' . esc_attr__( 'Edit', 'buddyforms' ) . '" class="dashicons dashicons-edit"> </span> ' . esc_attr__( 'Edit', 'buddyforms' ), '', '', 0, false ), get_the_ID(), $form_slug ),
							buddyforms_wp_kses_allowed_atts()
						);
					}
					echo '</li>';
				}
			}

			if ( $current_user_can_delete || $current_user_can_all ) {
				echo '<li>';
				echo '<a title="' . esc_attr__( 'Delete', 'buddyforms' ) . '"  id="' . get_the_ID() . '" class="bf_delete_post" href="#"><span aria-label="' . esc_attr__( 'Delete', 'buddyforms' ) . '" title="' . esc_attr__( 'Delete', 'buddyforms' ) . '" class="dashicons dashicons-trash"> </span> ' . esc_attr__( 'Delete', 'buddyforms' ) . '</a></li>';
				echo '</li>';
			}

			// Add custom actions to the entry
			do_action( 'buddyforms_the_loop_actions', get_the_ID() );

			$meta_tmp = ob_get_clean();

			// Display all actions
			echo wp_kses(
				apply_filters( 'buddyforms_the_loop_meta_html', $meta_tmp ),
				buddyforms_wp_kses_allowed_atts()
			);
		}

		do_action( 'buddyforms_the_loop_actions_last', get_the_ID() );
		?>
	</ul>
	<?php
}

/**
 * Determinate if the current user is the user of the given post
 *
 * @param $post_id
 *
 * @return bool
 */
function buddyforms_is_author( $post_id ) {

	$is_author = false;

	if ( get_post_field( 'post_author', $post_id ) == get_current_user_id() ) {
		$is_author = true;
	}

	$form_slug = get_post_field( '_bf_form_slug', $post_id );

	$is_author = apply_filters( 'buddyforms_user_can_edit', $is_author, $form_slug, $post_id );

	return $is_author;
}

/**
 * @param $post_status
 */
function buddyforms_post_status_readable( $post_status ) {
	echo wp_kses_post( buddyforms_get_post_status_readable( $post_status ) );
}

/**
 * @param $post_status
 *
 * @return string
 */
function buddyforms_get_post_status_readable( $post_status ) {
	if ( $post_status == 'publish' ) {
		return __( 'Published', 'buddyforms' );
	}

	if ( $post_status == 'draft' ) {
		return __( 'Draft', 'buddyforms' );
	}

	if ( $post_status == 'pending' ) {
		return __( 'Pending Review', 'buddyforms' );
	}

	if ( $post_status == 'future' ) {
		return __( 'Scheduled', 'buddyforms' );
	}

	if ( $post_status == 'awaiting-review' ) {
		return __( 'Awaiting Review', 'buddyforms' );
	}

	if ( $post_status == 'edit-draft' ) {
		return __( 'Edit Draft', 'buddyforms' );
	}

	return apply_filters( 'buddyforms_get_post_status_readable', $post_status );
}

/**
 * @param $post_status
 * @param $form_slug
 */
function buddyforms_post_status_css_class( $post_status, $form_slug ) {
	echo wp_kses_post( buddyforms_get_post_status_css_class( $post_status, $form_slug ) );
}

/**
 * @param $post_status
 * @param $form_slug
 *
 * @return string
 */
function buddyforms_get_post_status_css_class( $post_status, $form_slug ) {

	$post_status_css = $post_status;

	if ( $post_status == 'pending' ) {
		$post_status_css = 'bf-pending';
	}

	return apply_filters( 'buddyforms_post_status_css', $post_status_css, $form_slug );
}

/**
 * Allow to remove method for an hook when, it's a class method used and class don't have global for instanciation !
 *
 * @param string $hook_name
 * @param string $method_name
 * @param int    $priority
 *
 * @return bool
 */
function buddyforms_remove_filters_with_method_name( $hook_name = '', $method_name = '', $priority = 0 ) {
	global $wp_filter;

	// Take only filters on right hook name and priority
	if ( ! isset( $wp_filter[ $hook_name ][ $priority ] ) || ! is_array( $wp_filter[ $hook_name ][ $priority ] ) ) {
		return false;
	}

	// Loop on filters registered
	foreach ( (array) $wp_filter[ $hook_name ][ $priority ] as $unique_id => $filter_array ) {
		// Test if filter is an array ! (always for class/method)
		if ( isset( $filter_array['function'] ) && is_array( $filter_array['function'] ) ) {
			// Test if object is a class and method is equal to param !
			if ( is_object( $filter_array['function'][0] ) && get_class( $filter_array['function'][0] ) && $filter_array['function'][1] == $method_name ) {
				unset( $wp_filter[ $hook_name ][ $priority ][ $unique_id ] );
			}
		}
	}

	return false;
}

/**
 * Allow to remove method for an hook when, it's a class method used and class don't have variable, but you know the class name :)
 *
 * @param string $hook_name
 * @param string $class_name
 * @param string $method_name
 * @param int    $priority
 *
 * @return bool
 */
function buddyforms_remove_filters_for_anonymous_class( $hook_name = '', $class_name = '', $method_name = '', $priority = 0 ) {
	global $wp_filter;

	// Take only filters on right hook name and priority
	if ( ! isset( $wp_filter[ $hook_name ][ $priority ] ) || ! is_array( $wp_filter[ $hook_name ][ $priority ] ) ) {
		return false;
	}

	// Loop on filters registered
	foreach ( (array) $wp_filter[ $hook_name ][ $priority ] as $unique_id => $filter_array ) {
		// Test if filter is an array ! (always for class/method)
		if ( isset( $filter_array['function'] ) && is_array( $filter_array['function'] ) ) {
			// Test if object is a class, class and method is equal to param !
			if ( is_object( $filter_array['function'][0] ) && get_class( $filter_array['function'][0] ) && get_class( $filter_array['function'][0] ) == $class_name && $filter_array['function'][1] == $method_name ) {
				unset( $wp_filter[ $hook_name ][ $priority ][ $unique_id ] );
			}
		}
	}

	return false;
}

/**
 * Get all taxonomies
 *
 * @param $post_type
 *
 * @return
 * @package BuddyForms
 * @since 0.1-beta
 */
function buddyforms_taxonomies( $post_type ) {

	$taxonomies_array = get_object_taxonomies( $post_type, 'objects' );

	$taxonomies['none'] = 'Select a Taxonomy';

	foreach ( $taxonomies_array as $tax_slug => $tax ) {
		$taxonomies[ $tax->name ] = $tax->label;
	}

	return $taxonomies;
}

function buddyforms_metabox_go_pro() {

	buddyforms_go_pro(
		'<span> </span>',
		__( 'Full Control', 'buddyforms' ),
		array(
			__( 'Show form fields as a meta box on the admin edit screen', 'buddyforms' ),
			__( 'Control by user role who can create, edit and delete content', 'buddyforms' ),
			__( 'More registration options', 'buddyforms' ),
			__( 'Post status change email notifications', 'buddyforms' ),
			__( 'Turn off AJAX submission, local storage or JavaScript validation', 'buddyforms' ),
			__( 'No "Proudly brought to you by BuddyForms" link under your forms', 'buddyforms' ),
		),
		false
	);
	buddyforms_go_pro(
		'<span> </span>',
		__( 'More Post Options', 'buddyforms' ),
		array(
			__( 'All Post Types', 'buddyforms' ),
			__( 'Post Status', 'buddyforms' ),
			__( 'Comment Status', 'buddyforms' ),
			__( 'Front-end revisions', 'buddyforms' ),
			__( 'Category, tag and taxonomy fields', 'buddyforms' ),
		),
		false
	);
	buddyforms_go_pro(
		'<span> </span>',
		__( 'Know Your User', 'buddyforms' ) . '<p><small>' . __( 'Get deep Insights about your Submitter', 'buddyforms' ) . '</small></p>',
		array(
			__( 'IP Address', 'buddyforms' ),
			__( 'Referer', 'buddyforms' ),
			__( 'Browser', 'buddyforms' ),
			__( 'Platform', 'buddyforms' ),
			__( 'Reports', 'buddyforms' ),
			__( 'User Agent', 'buddyforms' ),
		)
	);
}

/**
 * Get field by slug
 *
 * @param $form_slug
 * @param $field_slug
 *
 * @return bool|array
 * @author Sven edited by gfirem
 */
function buddyforms_get_form_field_by_slug( $form_slug, $field_slug ) {
	$result_field = wp_cache_get( 'buddyforms_get_field_' . $field_slug . '_in_form_' . $form_slug, 'buddyforms' );
	if ( $result_field === false ) {
		global $buddyforms;
		if ( isset( $buddyforms[ $form_slug ]['form_fields'] ) ) {
			foreach ( $buddyforms[ $form_slug ]['form_fields'] as $field_key => $field ) {
				if ( $field['slug'] == $field_slug ) {
					$result_field = $field;
					wp_cache_set( 'buddyforms_get_field_' . $field_slug . '_in_form_' . $form_slug, $result_field, 'buddyforms' );

					return $result_field;
				}
			}
		}
	}

	return $result_field;
}

/**
 * Get field by slug
 *
 * @param $form_slug
 * @param $field_slug
 * @param string     $by
 *
 * @return bool|array
 * @since 2.5.11 Added the $by parameter to specify the comparison parameter
 * @author Sven edited by gfirem
 */
function buddyforms_get_form_field_by( $form_slug, $field_slug, $by = 'slug' ) {
	$result_field = wp_cache_get( 'buddyforms_get_field_' . $field_slug . '_in_form_' . $form_slug, 'buddyforms' );
	if ( $result_field === false ) {
		global $buddyforms;
		if ( isset( $buddyforms[ $form_slug ]['form_fields'] ) ) {
			foreach ( $buddyforms[ $form_slug ]['form_fields'] as $field_key => $field ) {
				if ( $field[ $by ] == $field_slug ) {
					$result_field = $field;
					wp_cache_set( 'buddyforms_get_field_' . $field_slug . '_in_form_' . $form_slug, $result_field, 'buddyforms' );

					return $result_field;
				}
			}
		}
	}

	return $result_field;
}

/**
 * Get field by ID
 *
 * @param $form_slug
 * @param $field_id
 *
 * @return bool|array
 * @since 2.4.6
 */
function buddyforms_get_form_field_by_id( $form_slug, $field_id ) {
	$result_field = wp_cache_get( 'buddyforms_get_field_' . $field_id . '_in_form_' . $form_slug, 'buddyforms' );
	if ( $result_field === false ) {
		global $buddyforms;
		if ( isset( $buddyforms[ $form_slug ]['form_fields'] ) ) {
			if ( isset( $buddyforms[ $form_slug ]['form_fields'] ) && isset( $buddyforms[ $form_slug ]['form_fields'][ $field_id ] ) ) {
				$result_field = $buddyforms[ $form_slug ]['form_fields'][ $field_id ];
				wp_cache_set( 'buddyforms_get_field_' . $field_id . '_in_form_' . $form_slug, $result_field, 'buddyforms' );

				return $result_field;
			}
		}
	}

	return $result_field;
}

/**
 * Return teh array of field belong to the form.
 *
 * @param $form_slug
 *
 * @return bool|array
 */
function buddyforms_get_form_fields( $form_slug ) {
	$result_field = wp_cache_get( 'buddyforms_get_form_fields' . $form_slug, 'buddyforms' );
	if ( $result_field === false ) {
		global $buddyforms;
		if ( empty( $form_slug ) ) {
			return false;
		}
		if ( isset( $buddyforms[ $form_slug ]['form_fields'] ) ) {
			$result_fields = $buddyforms[ $form_slug ]['form_fields'];
			wp_cache_set( 'buddyforms_get_form_fields' . $form_slug, $result_fields, 'buddyforms' );

			return $result_fields;
		}
	}

	return $result_field;
}

/**
 * Check if field type exist in a form
 *
 * @param $form_slug
 * @param $field_type
 *
 * @param string     $search_by
 *
 * @return bool
 * @since 2.5.15 added $search_by
 */
function buddyforms_exist_field_type_in_form( $form_slug, $field_type, $search_by = 'type' ) {
	$fields = buddyforms_get_form_fields( $form_slug );
	$exist  = false;
	if ( empty( $fields ) ) {
		return $exist;
	}
	foreach ( $fields as $field ) {
		if ( $field[ $search_by ] == $field_type ) {
			$exist = true;
			break;
		}
	}

	return $exist;
}

//
// Add Placeholder support top the wp editor
//
add_filter( 'mce_external_plugins', 'buddyforms_add_mce_placeholder_plugin' );
function buddyforms_add_mce_placeholder_plugin( $plugins ) {

	if ( is_admin() ) {
		return $plugins;
	}

	$plugins['placeholder'] = BUDDYFORMS_PLUGIN_URL . 'assets/resources/wp-tinymce-placeholder/mce.placeholder.js';

	return $plugins;
}

/**
 * Add garlic support to the wp editor for local save the content of the textarea
 *
 * @param $initArray
 *
 * @return mixed
 */
function buddyforms_tinymce_setup_function( $initArray ) {
	$initArray['setup'] = 'function(editor) {
				editor.on("change keyup", function(e){
					editor.save();
					jQuery(editor.getElement()).trigger(\'change\');
				});
			}';

	return $initArray;
}

/**
 * Get a form by slug
 *
 * @param $form_slug
 *
 * @return bool|array
 */
function buddyforms_get_form_by_slug( $form_slug ) {
	$value = wp_cache_get( 'buddyforms_form_by_slug_' . $form_slug, 'buddyforms' );
	if ( $value === false ) {
		global $buddyforms;
		if ( isset( $buddyforms[ $form_slug ] ) ) {
			$value = $buddyforms[ $form_slug ];
			wp_cache_set( 'buddyforms_form_by_slug_' . $form_slug, $value, 'buddyforms' );
		}
	}

	return $value;
}

/**
 * Get form option
 *
 * @param $form_slug
 * @param string    $option
 *
 * @return string|bool
 * @since 2.5.19
 */
function buddyforms_get_form_option( $form_slug, $option ) {
	$value = false;
	if ( ! empty( $form_slug ) && ! empty( $option ) ) {
		$cache_key = 'buddyforms_form_' . $form_slug . '_option_' . $option;
		$value     = wp_cache_get( $cache_key, 'buddyforms' );
		if ( $value === false ) {
			$bf_form = buddyforms_get_form_by_slug( $form_slug );
			if ( ! empty( $bf_form ) ) {
				$value = ( isset( $bf_form[ $option ] ) ) ? $bf_form[ $option ] : false;
				wp_cache_set( $cache_key, $value, 'buddyforms' );
			}
		}
	}

	return $value;
}

/**
 * Will return the form slug from post meta or the default. none if no form is attached
 *
 * @param $post_id
 *
 * @return mixed
 * @author Sven edited by gfirem
 */
function buddyforms_get_form_slug_by_post_id( $post_id ) {
	$value = wp_cache_get( 'buddyform_form_slug_' . $post_id, 'buddyforms' );
	if ( $value === false ) {
		$value = get_post_meta( $post_id, '_bf_form_slug', true );

		if ( empty( $value ) || ( isset( $value ) && $value == 'none' ) ) {
			$buddyforms_posttypes_default = get_option( 'buddyforms_posttypes_default' );

			$post_type = get_post_type( $post_id );

			if ( isset( $buddyforms_posttypes_default[ $post_type ] ) ) {
				$value = $buddyforms_posttypes_default[ $post_type ];
			}
		}

		wp_cache_set( 'buddyform_form_slug_' . $post_id, $value, 'buddyforms' );
	}

	return $value;
}

/**
 * Get the post types for teh created forms
 *
 * @return array
 */
function buddyforms_get_post_types_from_forms() {
	global $buddyforms;
	$result = array();
	if ( ! empty( $buddyforms ) ) {
		foreach ( $buddyforms as $form ) {
			$result[] = $form['post_type'];
		}
		$result = array_unique( $result );
	}

	return $result;
}


function buddyforms_get_post_types() {
	$post_types = array();

	// Generate the Post Type Array 'none' == Contact Form
	$post_types['bf_submissions'] = __( 'none', 'buddyforms' );
	$post_types['post']           = __( 'Post', 'buddyforms' );
	$post_types['page']           = __( 'Page', 'buddyforms' );

	if ( buddyforms_core_fs()->is__premium_only() ) {
		if ( buddyforms_core_fs()->is_plan( 'professional' ) || buddyforms_core_fs()->is_trial() ) {

			// Get all post types
			$post_types = get_post_types( array( 'show_ui' => true ), 'names', 'and' );

			// Generate the Post Type Array 'none' == Contact Form
			$post_types['bf_submissions'] = 'none';

			$post_types = buddyforms_sort_array_by_Array( $post_types, array( 'bf_submissions' ) );

			// Remove the 'buddyforms' post type from the post type array
			unset( $post_types['buddyforms'] );

			$post_types = apply_filters( 'buddyforms_form_builder_post_type', $post_types );

		}
	}

	return $post_types;
}

/**
 * This function return the dropdown populated with the pages of the site including the childs
 *
 * @param $name
 * @param $selected
 * @param string   $id
 * @param string   $default_option_string
 * @param string   $default_option_value
 * @param string   $view
 *
 * @return string
 * @author gfirem
 *
 * @since 2.5.10
 */
function buddyforms_get_all_pages_dropdown( $name, $selected, $id = '', $default_option_string = 'WordPress Default', $default_option_value = 'none', $view = 'form_builder' ) {
	if ( $default_option_string === 'WordPress Default' ) {
		$default_option_string = __( 'WordPress Default', 'buddyforms' );
	}
	$exclude       = array();
	$page_on_front = get_option( 'page_on_front' );
	if ( ! empty( $page_on_front ) && $page_on_front !== 'none' && is_numeric( $page_on_front ) && $page_on_front != $selected ) {
		$exclude[] = intval( $page_on_front );
	}

	if ( $view == 'form_builder' ) {
		$buddyforms_registration_page = get_option( 'buddyforms_registration_page' );
		if ( ! empty( $buddyforms_registration_page ) && $buddyforms_registration_page !== 'none' && is_numeric( $buddyforms_registration_page ) && $buddyforms_registration_page != $selected ) {
			$exclude[] = intval( $buddyforms_registration_page );
		}
	}

	$args = array(
		'depth'             => 0,
		'post_type'         => 'page',
		'exclude_tree'      => $exclude,
		'selected'          => $selected,
		'name'              => $name,
		'id'                => ! empty( $id ) ? $id : $name,
		'show_option_none'  => $default_option_string,
		'option_none_value' => $default_option_value,
		'sort_column'       => 'post_title',
		'echo'              => 0,
	);

	return wp_kses(
		wp_dropdown_pages( $args ),
		buddyforms_wp_kses_allowed_atts()
	);
}


function buddyforms_get_all_pages( $type = 'id', $view = 'form_builder', $exclude_global_submission_endpoint = false, $extra_exclude_ids = array(), $default_string = '' ) {
	$exclude = array();
	if ( empty( $default_string ) ) {
		$default_string = __( 'Select a Page', 'buddyforms' );
	}
	// get the page_on_front and exclude it from the query. This page should not get used for the endpoints
	$page_on_front = get_option( 'page_on_front' );
	if ( ! empty( $page_on_front ) ) {
		$exclude[] = $page_on_front;
	}

	if ( $view == 'form_builder' ) {
		$buddyforms_registration_page = get_option( 'buddyforms_registration_page' );
		if ( ! empty( $buddyforms_registration_page ) ) {
			$exclude[] = $buddyforms_registration_page;
		}
	}

	if ( ! empty( $exclude_global_submission_endpoint ) ) {
		$buddyforms_submissions_page = get_option( 'buddyforms_submissions_page' );
		if ( ! empty( $buddyforms_submissions_page ) ) {
			$exclude[] = $buddyforms_submissions_page;
		}
	}

	if ( ! empty( $extra_exclude_ids ) ) {
		$exclude = array_merge( $extra_exclude_ids, $exclude );
	}

	$args = array(
		'sort_order'  => 'asc',
		'sort_column' => 'post_title',
		'parent'      => - 1,
		'post_type'   => 'page',
		'post_status' => 'publish',
	);

	if ( ! empty( $exclude ) ) {
		$args['exclude'] = $exclude;
	}

	$pages = get_pages( $args );

	$all_pages         = array();
	$all_pages['none'] = $default_string;

	if ( $type == 'id' ) {
		// Generate the pages array by id
		foreach ( $pages as $page ) {
			$all_pages[ $page->ID ] = $page->post_title;
		}
	}

	if ( $type == 'name' ) {
		foreach ( $pages as $page ) {
			$all_pages[ $page->post_name ] = $page->post_title;
		}
	}

	return $all_pages;
}

add_action( 'admin_bar_menu', 'buddyform_admin_bar_shortcut', 60 );
/**
 * Add a short-code to the admin toolbar to edit the form in the current screen
 *
 * @param WP_Admin_Bar $wp_admin_bar
 */
function buddyform_admin_bar_shortcut( $wp_admin_bar ) {
	if ( is_admin() && is_user_logged_in() ) {
		return;
	}

	global $post, $buddyforms;

	if ( empty( $post->ID ) ) {
		return;
	}
	$form_slug = '';
	global $wp_query;
	if ( ! empty( $wp_query->query_vars['bf_form_slug'] ) ) {
		$form_slug = sanitize_title( $wp_query->query_vars['bf_form_slug'] );
	} elseif ( ! empty( $post->post_name ) ) {
		$form_slug = $post->post_name;
	}

	if ( empty( $form_slug ) && is_array( $buddyforms ) && ! array_key_exists( $form_slug, $buddyforms ) ) {
		return;
	}

	if ( ! current_user_can( 'buddyforms_' . $form_slug . '_create' ) ) {
		return;
	}

	$form = get_page_by_path( $form_slug, 'OBJECT', 'buddyforms' );

	if ( empty( $form ) ) {
		return;
	}

	$post_url = sprintf( 'post.php?post=%s&action=edit', $form->ID );

	$args = array(
		'id'    => 'buddyforms-admin-edit-form',
		'title' => __( 'Edit BuddyForm', 'buddyforms' ),
		'href'  => admin_url( $post_url ),
		'meta'  => array(
			'data-post_id' => 33,
			'class'        => 'admin-bar dashicons-before dashicons-buddyforms',
		),
	);

	$wp_admin_bar->add_node( $args );
}

add_action( 'buddyforms_form_hero_last', 'buddyforms_form_footer_terms' );
function buddyforms_form_footer_terms( $html ) {

	$buddyforms_gdpr = get_option( 'buddyforms_gdpr' );

	$html .= ' <div class="terms"><p>';
	if ( ! empty( $buddyforms_gdpr['terms_label'] ) ) {
		$html .= '<span id="" class="buddyforms_terms_label">' . $buddyforms_gdpr['terms_label'] . '</span> ';
	}

	if ( isset( $buddyforms_gdpr['terms'] ) && $buddyforms_gdpr['terms'] != 'none' ) {
		$html .= '<a id="" class="" href="' . get_permalink( $buddyforms_gdpr['terms'] ) . '">' . get_the_title( $buddyforms_gdpr['terms'] ) . '</a>';
	}
	$html .= '</p></div>';

	return $html;
}

/**
 * This function is an internal implementation to generate the nonce base on specific user.
 * We create this to generate nonce for user not logged in
 *
 * @readmore wp-includes/pluggable.php:2147
 *
 * @param int    $action
 * @param int    $user_id
 * @param string $token
 *
 * @return bool|string
 * @since 2.5.10 Added the token parameter to emulate loggout user nonce
 */
function buddyforms_create_nonce( $action = - 1, $user_id = 0, $token = '' ) {
	if ( $user_id === 0 ) {
		$user = wp_get_current_user();
		$uid  = (int) $user->ID;
		if ( ! $uid ) {
			/** This filter is documented in wp-includes/pluggable.php */
			$uid = apply_filters( 'nonce_user_logged_out', $uid, $action );
		}
		$token = wp_get_session_token();
	} else {
		$uid = $user_id;
	}
	$i = wp_nonce_tick();

	return substr( wp_hash( $i . '|' . $action . '|' . $uid . '|' . $token, 'nonce' ), - 12, 10 );
}

function buddyforms_form_display_message( $form_slug, $post_id, $source = 'after_submit_message_text' ) {
	global $buddyforms;
	$display_message = buddyforms_default_message_on_create();
	if ( ! empty( $buddyforms[ $form_slug ][ $source ] ) ) {
		$display_message = $buddyforms[ $form_slug ][ $source ];
	} else {
		if ( $source !== 'after_submit_message_text' ) {
			$display_message = buddyforms_default_message_on_update();
		}
	}
	$display_message = apply_filters( 'buddyforms_form_display_message', $display_message, $form_slug, $post_id, $source );
	if ( ! empty( $buddyforms[ $form_slug ]['attached_page'] ) ) {
		$permalink       = get_permalink( $buddyforms[ $form_slug ]['attached_page'] );
		$display_message = str_ireplace( '[edit_link]', '<a title="' . __( 'Edit Post', 'buddyforms' ) . '" href="' . $permalink . 'edit/' . $form_slug . '/' . $post_id . '">' . __( 'Continue Editing', 'buddyforms' ) . '</a>', $display_message );
	}
	$singular_name   = isset( $buddyforms[ $form_slug ]['singular_name'] ) ? (string) $buddyforms[ $form_slug ]['singular_name'] : '';
	$display_message = str_ireplace( '[form_singular_name]', $singular_name, $display_message );
	$display_message = str_ireplace( '[post_title]', get_the_title( $post_id ), $display_message );
	$display_message = str_ireplace( '[post_link]', '<a title="' . __( 'Display Post', 'buddyforms' ) . '" href="' . get_permalink( $post_id ) . '">' . __( 'Display Post', 'buddyforms' ) . '</a>', $display_message );

	return do_shortcode( $display_message );
}

function buddyforms_user_fields_array() {
	return array(
		'user_login',
		'user_email',
		'user_first',
		'user_last',
		'user_pass',
		'user_website',
		'display_name',
		'user_bio',
		'country',
		'state',
	);
}

function buddyforms_default_message_on_update() {
	return __( 'Form Updated Successfully.', 'buddyforms' );
}

function buddyforms_default_message_on_empty_submission_list() {
	return __( 'There were no posts found. Create your first post [bf_new_submission_link name="Now"]!', 'buddyforms' );
}

function buddyforms_default_message_on_create() {
	return __( 'Form Submitted Successfully.', 'buddyforms' );
}

/**
 * Whether the current visitor may upload files through the given form.
 *
 * @param string $form_slug
 *
 * @return bool
 * @since 2.10.1
 */
function buddyforms_current_user_can_upload_to_form( $form_slug ) {
	global $buddyforms;

	if ( empty( $form_slug ) || empty( $buddyforms[ $form_slug ] ) ) {
		return false;
	}

	$allow_public_submit = isset( $buddyforms[ $form_slug ]['public_submit'] ) && 'public_submit' === $buddyforms[ $form_slug ]['public_submit'];
	if ( $allow_public_submit ) {
		return true;
	}

	$current_user_id = get_current_user_id();

	return bf_user_can( $current_user_id, 'buddyforms_' . $form_slug . '_edit', array(), $form_slug )
		|| bf_user_can( $current_user_id, 'buddyforms_' . $form_slug . '_create', array(), $form_slug )
		|| bf_user_can( $current_user_id, 'buddyforms_' . $form_slug . '_draft', array(), $form_slug );
}

/**
 * Capability needed to create, change and delete forms in the form builder.
 *
 * Forms decide who can register and with which role, which post types visitors can write to and which
 * roles get BuddyForms permissions, so by default only administrators can manage them.
 *
 * @return string
 * @since 2.10.10
 */
function buddyforms_form_builder_capability() {
	/**
	 * Filter the capability needed to manage forms in the form builder.
	 *
	 * @param string $capability Default 'manage_options'.
	 *
	 * @since 2.10.10
	 */
	$capability = apply_filters( 'buddyforms_form_builder_capability', 'manage_options' );

	return ( is_string( $capability ) && '' !== $capability ) ? $capability : 'manage_options';
}

/**
 * Whether the current user can manage forms in the form builder.
 *
 * @return bool
 * @since 2.10.10
 */
function buddyforms_current_user_can_manage_forms() {
	return current_user_can( buddyforms_form_builder_capability() );
}

/**
 * Whether the current user can load an existing entry into a form to change it.
 *
 * The entry must belong to the form, be of the form's post type, and the user needs the form's "all"
 * permission or be its author with the edit permission (or draft and create permissions for a draft).
 * The buddyforms_user_can_edit filter can grant more.
 *
 * @param string $form_slug
 * @param int    $post_id
 *
 * @return bool
 * @since 2.10.10
 */
function buddyforms_current_user_can_edit_entry( $form_slug, $post_id ) {
	global $buddyforms;

	$post_id  = absint( $post_id );
	$the_post = ! empty( $post_id ) ? get_post( $post_id ) : null;
	if ( empty( $the_post ) || empty( $form_slug ) || ! is_string( $form_slug ) || empty( $buddyforms[ $form_slug ] ) ) {
		return false;
	}

	if ( get_post_meta( $post_id, '_bf_form_slug', true ) !== $form_slug ) {
		return false;
	}

	if ( empty( $buddyforms[ $form_slug ]['post_type'] ) || $the_post->post_type !== $buddyforms[ $form_slug ]['post_type'] ) {
		return false;
	}

	$current_user_id = get_current_user_id();
	$user_can_edit   = false;
	if ( bf_user_can( $current_user_id, 'buddyforms_' . $form_slug . '_all', array(), $form_slug ) ) {
		$user_can_edit = true;
	} elseif ( ! empty( $current_user_id ) && (int) $the_post->post_author === $current_user_id ) {
		$current_user_can_edit = bf_user_can( $current_user_id, 'buddyforms_' . $form_slug . '_edit', array(), $form_slug );
		if ( 'draft' === $the_post->post_status ) {
			$current_user_can_create = bf_user_can( $current_user_id, 'buddyforms_' . $form_slug . '_create', array(), $form_slug );
			$current_user_can_draft  = bf_user_can( $current_user_id, 'buddyforms_' . $form_slug . '_draft', array(), $form_slug );
			$user_can_edit           = ( $current_user_can_draft || $current_user_can_edit ) && $current_user_can_create;
		} else {
			$user_can_edit = $current_user_can_edit;
		}
	}

	return (bool) apply_filters( 'buddyforms_user_can_edit', $user_can_edit, $form_slug, $post_id );
}

/**
 * Whether the current user can open an existing entry, or one of its revisions, in a form.
 *
 * New entries (auto-drafts) are always fine. A registration form entry can only be opened by the user it
 * belongs to or by users with the form's "all" permission; any other entry needs
 * buddyforms_current_user_can_edit_entry().
 *
 * @param string $form_slug
 * @param int    $post_id
 * @param int    $revision_id
 *
 * @return bool
 * @since 2.10.10
 */
function buddyforms_current_user_can_load_entry( $form_slug, $post_id, $revision_id = 0 ) {
	global $buddyforms;

	$post_id     = absint( $post_id );
	$revision_id = absint( $revision_id );

	if ( ! empty( $revision_id ) && (int) wp_is_post_revision( $revision_id ) !== $post_id ) {
		return false;
	}

	if ( empty( $revision_id ) && 'auto-draft' === get_post_status( $post_id ) ) {
		return true;
	}

	if ( ! empty( $buddyforms[ $form_slug ]['form_type'] ) && 'registration' === $buddyforms[ $form_slug ]['form_type'] ) {
		$current_user_id = get_current_user_id();
		if ( empty( $current_user_id ) || get_post_meta( $post_id, '_bf_form_slug', true ) !== $form_slug ) {
			return false;
		}
		if ( bf_user_can( $current_user_id, 'buddyforms_' . $form_slug . '_all', array(), $form_slug ) ) {
			return true;
		}

		return (int) get_post_field( 'post_author', $post_id ) === $current_user_id
			|| (int) get_post_meta( $post_id, '_bf_registration_user_id', true ) === $current_user_id;
	}

	return buddyforms_current_user_can_edit_entry( $form_slug, $post_id );
}

/**
 * Keep only the attachments a submission can link to an entry.
 *
 * An upload or featured image field may only point to files that already belong to the entry
 * (attached to it, saved in the field or set as its featured image) or to files the current
 * visitor uploaded that are not attached to anything yet.
 *
 * @param string|array $attachment_ids Comma separated IDs or an array of IDs from the request.
 * @param int          $post_id        The entry being saved.
 * @param array        $field          The form field.
 *
 * @return array
 * @since 2.10.10
 */
function buddyforms_filter_submitted_attachment_ids( $attachment_ids, $post_id, $field = array() ) {
	$requested = is_array( $attachment_ids ) ? $attachment_ids : explode( ',', (string) $attachment_ids );
	$post_id   = absint( $post_id );

	$current = array();
	if ( ! empty( $post_id ) ) {
		if ( ! empty( $field['slug'] ) ) {
			$stored = get_post_meta( $post_id, $field['slug'], true );
			if ( is_string( $stored ) || is_numeric( $stored ) ) {
				$current = array_map( 'absint', explode( ',', (string) $stored ) );
			}
		}
		$current[] = (int) get_post_thumbnail_id( $post_id );
	}

	// On multisite a featured image can come from the site that shows the form while the entry is saved
	// on the form's site; look the file up where it was uploaded.
	$source_blog_id = 0;
	if ( is_multisite() && ms_is_switched() && ! empty( $field['type'] ) && 'featured_image' === $field['type'] && ! empty( $GLOBALS['_wp_switched_stack'] ) ) {
		$source_blog_id = (int) end( $GLOBALS['_wp_switched_stack'] );
	}

	$current_user_id = get_current_user_id();
	$allowed         = array();
	foreach ( $requested as $attachment_id ) {
		$attachment_id = is_scalar( $attachment_id ) ? absint( trim( (string) $attachment_id ) ) : 0;
		if ( empty( $attachment_id ) || in_array( $attachment_id, $allowed, true ) ) {
			continue;
		}
		$attachment = $source_blog_id ? get_blog_post( $source_blog_id, $attachment_id ) : get_post( $attachment_id );
		if ( empty( $attachment ) || 'attachment' !== $attachment->post_type ) {
			continue;
		}
		$parent_id = (int) $attachment->post_parent;
		if ( ( ! $source_blog_id && ! empty( $post_id ) && $parent_id === $post_id ) || in_array( $attachment_id, $current, true ) ) {
			$allowed[] = $attachment_id;
		} elseif ( 0 === $parent_id && (int) $attachment->post_author === $current_user_id ) {
			$allowed[] = $attachment_id;
		}
	}

	/**
	 * Filter the attachments a submission can link to an entry.
	 *
	 * @param array $allowed   Attachment IDs that passed the checks.
	 * @param array $requested Attachment IDs from the request.
	 * @param int   $post_id   The entry being saved.
	 * @param array $field     The form field.
	 *
	 * @since 2.10.10
	 */
	return array_map( 'absint', (array) apply_filters( 'buddyforms_submitted_attachment_ids', $allowed, $requested, $post_id, $field ) );
}

/**
 * Delete the files of an upload field when its entry is deleted, only the ones attached to that entry.
 *
 * @param string|array $attachment_ids Comma separated IDs or an array of IDs from the field value.
 * @param int          $post_id        The deleted entry.
 *
 * @since 2.10.10
 */
function buddyforms_delete_entry_attachments( $attachment_ids, $post_id ) {
	$attachment_ids = is_array( $attachment_ids ) ? $attachment_ids : explode( ',', (string) $attachment_ids );
	foreach ( $attachment_ids as $attachment_id ) {
		$attachment_id = is_scalar( $attachment_id ) ? absint( $attachment_id ) : 0;
		if ( empty( $attachment_id ) || 'attachment' !== get_post_type( $attachment_id ) ) {
			continue;
		}
		if ( (int) get_post_field( 'post_parent', $attachment_id ) !== (int) $post_id ) {
			continue;
		}
		wp_delete_attachment( $attachment_id, true );
	}
}

add_action( 'wp_ajax_nopriv_handle_dropped_media', 'buddyforms_upload_handle_dropped_media' );

add_action( 'wp_ajax_handle_dropped_media', 'buddyforms_upload_handle_dropped_media' );
function buddyforms_upload_handle_dropped_media() {
	check_ajax_referer( 'fac_drop', 'nonce' );
	$form_slug = isset( $_POST['form_slug'] ) ? sanitize_text_field( wp_unslash( $_POST['form_slug'] ) ) : '';
	if ( buddyforms_current_user_can_upload_to_form( $form_slug ) ) {
		status_header( 200 );
		$newupload = 0;
		if ( ! empty( $_FILES ) ) {
			$files = $_FILES;
			foreach ( $files as $file_id => $file ) {
				$newupload = media_handle_upload( $file_id, 0 );
			}
		}

		if ( is_wp_error( $newupload ) ) {
			status_header( '500' );
			echo wp_kses_post( $newupload->get_error_message() );
		} else {
			status_header( '200' );
			echo wp_kses_post( $newupload );
		}
		die();
	} else {
		die();
	}

}

add_action( 'wp_ajax_nopriv_handle_deleted_media', 'buddyforms_upload_handle_delete_media' );
add_action( 'wp_ajax_handle_deleted_media', 'buddyforms_upload_handle_delete_media' );
function buddyforms_upload_handle_delete_media() {
	check_ajax_referer( 'fac_drop', 'nonce' );
	if ( isset( $_REQUEST['media_id'] ) ) {
		$post_id         = absint( $_REQUEST['media_id'] );
		$post            = get_post( $post_id );
		$current_user_id = get_current_user_id();
		// Visitors who are not logged in all share user ID 0, so they cannot prove they uploaded the file.
		if ( ! empty( $post ) && 'attachment' === $post->post_type && ! empty( $current_user_id ) && (int) $post->post_author === $current_user_id ) {
			$status = wp_delete_attachment( $post_id, true );
		} else {
			$status = false;
		}

		if ( $status ) {
			echo wp_json_encode( array( 'status' => 'OK' ) );
		} else {
			echo wp_json_encode( array( 'status' => 'FAILED' ) );
		}
	}

	die();
}

/**
 * Send a JSON response for the upload from URL field and stop.
 *
 * @param string $status
 * @param string $response
 * @param int    $attachment_id
 */
function buddyforms_upload_image_from_url_response( $status, $response, $attachment_id = 0 ) {
	$result = array(
		'status'   => $status,
		'response' => $response,
	);
	if ( ! empty( $attachment_id ) ) {
		$result['attachment_id'] = $attachment_id;
	}
	echo wp_json_encode( $result );
	die();
}

add_action( 'wp_ajax_nopriv_upload_image_from_url', 'buddyforms_upload_image_from_url' );
add_action( 'wp_ajax_upload_image_from_url', 'buddyforms_upload_image_from_url' );
function buddyforms_upload_image_from_url() {
	global $buddyforms;

	check_ajax_referer( 'fac_drop', 'nonce' );

	$url       = isset( $_REQUEST['url'] ) ? esc_url_raw( urldecode( wp_unslash( $_REQUEST['url'] ) ), array( 'http', 'https' ) ) : '';
	$file_id   = isset( $_REQUEST['id'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['id'] ) ) : '';
	$form_slug = isset( $_REQUEST['form_slug'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['form_slug'] ) ) : '';

	if ( empty( $url ) || empty( $file_id ) ) {
		buddyforms_upload_image_from_url_response( 'FAILED', __( 'Wrong Format or Empty Url.', 'buddyforms' ) );
	}

	if ( ! buddyforms_current_user_can_upload_to_form( $form_slug ) ) {
		buddyforms_upload_image_from_url_response( 'FAILED', __( 'You are not allowed to upload files with this form.', 'buddyforms' ) );
	}

	// The accepted types come from the field settings, never from the request.
	$field = buddyforms_get_form_field_by_slug( $form_slug, $file_id );
	if ( empty( $field ) || 'upload' !== $field['type'] || empty( $field['upload_from_url'] ) ) {
		buddyforms_upload_image_from_url_response( 'FAILED', __( 'Wrong Format or Empty Url.', 'buddyforms' ) );
	}
	$allowed_types  = get_allowed_mime_types();
	$accepted_files = array();
	$extensions     = ! empty( $field['accepted_files'] ) ? (array) $field['accepted_files'] : array( 'jpg|jpeg|jpe' );
	foreach ( $extensions as $extension ) {
		if ( isset( $allowed_types[ $extension ] ) && 0 === strpos( $allowed_types[ $extension ], 'image/' ) ) {
			$accepted_files[] = $allowed_types[ $extension ];
		}
	}

	// wp_safe_remote_get rejects local and private network addresses.
	$url_response = wp_safe_remote_get(
		$url,
		array(
			'timeout'             => 10,
			'limit_response_size' => wp_max_upload_size(),
		)
	);
	if ( is_wp_error( $url_response ) || 200 !== (int) wp_remote_retrieve_response_code( $url_response ) ) {
		buddyforms_upload_image_from_url_response( 'FAILED', __( 'Error downloading image.', 'buddyforms' ) );
	}

	$image_data             = wp_remote_retrieve_body( $url_response );
	$image_data_information = ! empty( $image_data ) ? @getimagesizefromstring( $image_data ) : false;
	if ( empty( $image_data_information['mime'] ) ) {
		buddyforms_upload_image_from_url_response( 'FAILED', __( 'The Url provided is not an image.', 'buddyforms' ) );
	}

	$image_mime_information = $image_data_information['mime'];
	if ( ! in_array( $image_mime_information, $accepted_files, true ) ) {
		buddyforms_upload_image_from_url_response(
			'FAILED',
			sprintf(
				/* translators: %s: MIME type of the uploaded file. */
				__( 'File type %s is not allowed.', 'buddyforms' ),
				$image_mime_information
			)
		);
	}

	$extension   = wp_get_default_extension_for_mime_type( $image_mime_information );
	$file_name   = sanitize_file_name( $file_id . '.' . ( $extension ? $extension : 'png' ) );
	$upload_file = wp_upload_bits( $file_name, null, $image_data );
	if ( ! empty( $upload_file['error'] ) ) {
		buddyforms_upload_image_from_url_response( 'FAILED', __( 'Error uploading image.', 'buddyforms' ) );
	}

	$wp_filetype   = wp_check_filetype( $upload_file['file'], null );
	$attachment    = array(
		'post_mime_type' => $wp_filetype['type'],
		'post_title'     => preg_replace( '/\.[^.]+$/', '', wp_basename( $upload_file['file'] ) ),
		'post_content'   => '',
		'post_status'    => 'inherit',
	);
	$attachment_id = wp_insert_attachment( $attachment, $upload_file['file'] );
	if ( empty( $attachment_id ) || is_wp_error( $attachment_id ) ) {
		buddyforms_upload_image_from_url_response( 'FAILED', __( 'Error uploading image.', 'buddyforms' ) );
	}

	buddyforms_upload_image_from_url_response( 'OK', wp_get_attachment_thumb_url( $attachment_id ), $attachment_id );
}

/**
 * Check if a file was include into the global php queue
 *
 * @param $file_name
 *
 * @return bool
 * @since 2.2.8
 *
 * @author gfirem
 */
function buddyforms_check_loaded_file( $file_name ) {
	$includes_files = get_included_files();

	return in_array( $file_name, $includes_files );
}


function buddyform_get_role_names() {

	global $wp_roles;

	if ( ! isset( $wp_roles ) ) {
		$wp_roles = new WP_Roles();
	}

	return $wp_roles->get_names();
}

/**
 * Get a tag inside a shortcode from a given content.
 *
 * @param array  $shortcodes
 * @param array  $targets_tags
 * @param string $content
 *
 * @return string
 * @since 2.3.1
 */
function buddyforms_get_shortcode_tag( $shortcodes, $targets_tags, $content ) {
	if ( ! is_array( $shortcodes ) || ! is_array( $targets_tags ) ) {
		return '';
	}

	foreach ( $shortcodes as $shortcode ) {
		$regrex = sprintf( '(\[%s)(.*?)form_slug=\"(.*?)\"', $shortcode );
		preg_match_all( "/$regrex/m", $content, $match );
		if ( ! empty( $match ) && ! empty( $match[1][0] ) && $match[1][0] === '[' . $shortcode && ! empty( ( $match[3][0] ) ) ) {
			return $match[3][0];
		}
	}

	$pattern = get_shortcode_regex();
	$result  = '';

	preg_replace_callback(
		"/$pattern/m",
		function ( $tag ) use ( $shortcodes, $targets_tags, &$result ) {
			foreach ( $shortcodes as $shortcode_item ) {
				if ( $shortcode_item === $tag[2] ) {
					$attributes = shortcode_parse_atts( $tag[3] );
					if ( ! empty( $attributes ) ) {
						foreach ( $targets_tags as $target_item ) {
							if ( array_key_exists( $target_item, $attributes ) ) {
								$result = $attributes[ $target_item ];

								return $tag[0];
							}
						}
					}
				}
			}

			return $tag[0];
		},
		$content
	);

	return $result;
}

/**
 * Extract the form slug from a html inside the given content reading the inout hidden with the Id `form_slug`
 *
 * @param $content
 *
 * @return string
 */
function buddyforms_get_form_slug_from_html( $content ) {
	if ( ! empty( $content ) ) {
		try {
			libxml_use_internal_errors( true );
			$dom                  = new DOMDocument();
			$dom->validateOnParse = false;
			$content              = mb_convert_encoding( $content, 'HTML-ENTITIES', 'UTF-8' );
			$dom->loadHTML( $content );
			$form_input_node = $dom->getElementById( 'form_slug' );
			libxml_use_internal_errors( false );
			if ( ! empty( $form_input_node ) && $form_input_node instanceof DOMElement ) {
				return $form_input_node->getAttribute( 'value' );
			}
		} catch ( Exception $e ) {

		}
	}

	return '';
}

/**
 * Extract the form slug from a shortcode inside the given content
 *
 * @param $content
 * @param array   $shortcodes
 *
 * @return string
 */
function buddyforms_get_form_slug_from_shortcode( $content, $shortcodes = array( 'bf', 'buddyforms_form' ) ) {
	$form_slug = buddyforms_get_shortcode_tag( $shortcodes, array( 'form_slug', 'id' ), $content );

	if ( is_numeric( $form_slug ) ) {
		$form_post = get_post( $form_slug );
		$form_slug = $form_post->post_name;
	}

	return $form_slug;
}

/**
 * Extract the form slug from a shortcode inside the given content, if exist the shortcode or reading the hidden input form_slug from the html
 *
 * @param $content
 * @param array   $shortcodes
 *
 * @return string
 */
function buddyforms_get_form_slug_from_content( $content, $shortcodes = array( 'bf-list-submissions', 'buddyforms_form', 'buddyforms_list_all', 'buddyforms_the_loop', 'bf', 'buddyforms_reset_password' ) ) {
	// Extract from the a shortcode inside the content
	$form_slug = buddyforms_get_shortcode_tag( $shortcodes, array( 'form_slug', 'id' ), $content );
	// Extract form the html inside the content, reading the hidden input form_slug
	if ( empty( $form_slug ) ) {
		// use regex to extract
		$regex = array();
		preg_match( '/<input type="hidden" name="form_slug" value="(.*?)" id="form_slug"/m', $content, $regex );
		if ( ! empty( $regex ) && isset( $regex[1] ) ) {
			if ( is_array( $regex[1] ) ) {
				$form_slug = $regex[1][0];
			} else {
				$form_slug = $regex[1];
			}
		}
		if ( empty( $form_slug ) ) {
			$regex = array();
			preg_match( '/"bf_form_slug":"(.+?)"(?=.")/m', $content, $regex );// gutenberg block
			if ( ! empty( $regex ) && isset( $regex[1] ) ) {
				$form_slug = $regex[1];
			}
		}
		if ( empty( $form_slug ) ) {
			$regex = array();
			preg_match( '/"bf_form_slug":"(.*)"/m', $content, $regex );// gutenberg block
			if ( ! empty( $regex ) && isset( $regex[1] ) ) {
				$form_slug = $regex[1];
			}
		}
	}

	if ( is_numeric( $form_slug ) ) {
		$form_post = get_post( $form_slug );
		$form_slug = $form_post->post_name;
	}

	return $form_slug;
}


/**
 * Detext if is gutenberg
 *
 * @return boolean
 */
function buddyforms_is_gutenberg_page() {
	if ( function_exists( 'is_gutenberg_page' ) &&
		 is_gutenberg_page()
	) {
		// The Gutenberg plugin is on.
		return true;
	}

	require_once ABSPATH . 'wp-admin/includes/screen.php';
	require_once ABSPATH . 'wp-admin/includes/admin.php';
	$current_screen = get_current_screen();
	if ( method_exists( $current_screen, 'is_block_editor' ) &&
		 $current_screen->is_block_editor()
	) {
		// Gutenberg page on 5+.
		return true;
	}

	return false;
}

/**
 * This function secure the array of options to use in the buddyformsGlobal
 *
 * @param $options
 * @param $form_slug
 * @param $bf_post_id
 *
 * @return mixed
 * @since 2.4.0
 */
function buddyforms_filter_frontend_js_form_options( $options, $form_slug, $bf_post_id = 0 ) {
	/**
	 * Let the user change the user granted options to use in the frontend global variable buddyformsGlobal
	 *
	 * @param array granted keys from the options
	 * @param string The form slug from the global wp_query
	 * @param number The current post id form the wp_query. This can be empty when the form is creating an entry.
	 *
	 * @since 2.4.0
	 */
	$granted = apply_filters(
		'buddyforms_frontend_granted_forms_option',
		array(
			'status',
			'form_fields',
			'draft_action',
			'js_validation',
		),
		$form_slug,
		$bf_post_id
	);
	$result = array();
	foreach ( $granted as $item ) {
		if ( isset( $options[ $item ] ) ) {
			$result[ $item ] = $options[ $item ];
		}
	}
	// Filter the field options
	$remove_field_options = apply_filters(
		'buddyforms_remove_frontend_forms_fields_option',
		array(
			'captcha_private_key',
		),
		$form_slug,
		$bf_post_id
	);
	if ( ! empty( $result['form_fields'] ) ) {
		foreach ( $remove_field_options as $remove_field ) {
			foreach ( $result['form_fields'] as $field_id => $field ) {
				if ( isset( $field[ $remove_field ] ) ) {
					unset( $result['form_fields'][ $field_id ][ $remove_field ] );
				}
			}
		}
	}

	return $result;
}

/**
 * Retrieve the form slug from different sources
 *
 * @return string
 * @since 2.4.0
 */
function buddyforms_get_form_slug() {
	$form_slug = '';
	global $wp_query, $post;
	if ( ! empty( $wp_query->query_vars['bf_form_slug'] ) ) {
		$form_slug = sanitize_title( $wp_query->query_vars['bf_form_slug'] );
	} elseif ( ! empty( $_GET['form_slug'] ) ) {
		$form_slug = sanitize_title( wp_unslash( $_GET['form_slug'] ) );
	} elseif ( ! empty( $wp_query->query_vars['form_slug'] ) ) {
		$form_slug = sanitize_title( $wp_query->query_vars['form_slug'] );
	} elseif ( ! empty( $post ) ) {
		$post_content = ! empty( $content ) ? $content : $post->post_content;
		if ( ! empty( $post->post_name ) && $post->post_type === 'buddyforms' ) {
			$form_slug = $post->post_name;
		} elseif ( ! empty( $post_content ) ) {
			// Extract the shortcode inside the content
			$form_slug = buddyforms_get_form_slug_from_content( $post_content );
			if ( empty( $form_slug ) ) {
				$form_slug = buddyforms_get_form_slug_by_post_id( $post->ID );
			}
		}
	} elseif ( function_exists( 'bp_current_component' ) && function_exists( 'bp_current_action' ) && function_exists( 'buddyforms_members_get_form_by_member_type' ) ) {
		global $buddyforms_member_tabs;
		$bp_action    = bp_current_action();
		$bp_component = bp_current_component();
		if ( ! empty( $buddyforms_member_tabs ) && 'xprofile' !== $bp_component ) {
			$form_slug = ! empty( $buddyforms_member_tabs[ bp_current_component() ][ bp_current_action() ] ) ? $buddyforms_member_tabs[ bp_current_component() ][ bp_current_action() ] : '';
			if ( $form_slug . '-create' !== $bp_action && $form_slug . '-edit' !== $bp_action && $form_slug . '-revision' !== $bp_action ) {
				$member_type = bp_get_member_type( get_current_user_id() );
				$form_slug   = buddyforms_members_get_form_by_member_type( $member_type );
				if ( ! $form_slug ) {
					$form_slug = buddyforms_members_get_form_by_member_type( 'none' );
				}
			}
		}
	}

	return $form_slug;
}

/**
 * Check if the draft is enabled for the given form slug
 *
 * @param $form_slug
 * @param string    $permission
 *
 * @return bool
 * @since 2.5.14
 * @author gfirem
 */
function buddyforms_is_permission_enabled( $form_slug, $permission = 'draft' ) {
	$result = wp_cache_get( 'buddyforms_user_capability_for_' . $form_slug . '_draft', 'buddyforms' );
	if ( ! empty( $form_slug ) && $result === false ) {
		/** @var WP_User $current_user */
		$current_user = wp_get_current_user();
		if ( empty( $current_user ) ) {
			$result = false;
		} else {
			$result = bf_user_can( $current_user->ID, 'buddyforms_' . $form_slug . '_' . $permission, array(), $form_slug );
		}
		wp_cache_set( 'buddyforms_user_capability_for_' . $form_slug . '_draft', $result, 'buddyforms' );
	}

	return $result;
}

/**
 * Get the form actions. This function is used to handle the form actions if the form have a form_action element or if not
 *
 * @param $form Form
 * @param $form_slug
 * @param $post_id
 * @param $field_options
 *
 * @return Form
 * @since 2.4.0
 */
function buddyforms_form_action_buttons( $form, $form_slug, $post_id, $field_options ) {
	global $buddyforms;
	$exist_field_status = buddyforms_exist_field_type_in_form( $form_slug, 'status' );

	$is_draft_permission_enabled = buddyforms_is_permission_enabled( $form_slug );

	$is_form_element_action = ! empty( $field_options );
	if ( $is_form_element_action ) {
		$is_field_publish_enabled     = empty( $field_options['disabled_publish'] );
		$is_edit_permission_enabled   = buddyforms_is_permission_enabled( $form_slug, 'edit' );
		$is_create_permission_enabled = buddyforms_is_permission_enabled( $form_slug, 'create' );
		$is_draft_enabled             = $is_draft_permission_enabled || ( $is_create_permission_enabled && ! $is_edit_permission_enabled && $is_draft_permission_enabled );
	} else {
		$is_draft_enabled         = $is_draft_permission_enabled;
		$is_field_publish_enabled = true;
	}

	$bfdesign    = isset( $buddyforms[ $form_slug ]['layout'] ) ? $buddyforms[ $form_slug ]['layout'] : array();
	$form_type   = isset( $buddyforms[ $form_slug ]['form_type'] ) ? $buddyforms[ $form_slug ]['form_type'] : '';
	$form_status = isset( $buddyforms[ $form_slug ]['status'] ) ? $buddyforms[ $form_slug ]['status'] : 'publish';

	$button_class = ! empty( $bfdesign['button_class'] ) ? $bfdesign['button_class'] : '';

	$include_form_draft_button = apply_filters( 'buddyforms_include_form_draft_button', true, $form_slug, $form, $post_id );

	if ( $is_draft_enabled && $include_form_draft_button ) {
		if ( ! $exist_field_status && $form_type === 'post' && is_user_logged_in() ) {
			$bf_draft_button_text    = ! empty( $bfdesign['draft_text'] ) ? $bfdesign['draft_text'] : apply_filters( 'buddyforms_draft_button_text', __( 'Save as draft', 'buddyforms' ), $form_slug );
			$bf_draft_button_classes = 'bf-draft ' . $button_class;
			$bf_draft_button         = new Element_Button(
				$bf_draft_button_text,
				'submit',
				array(
					'id'             => $form_slug . '-draft',
					'class'          => $bf_draft_button_classes,
					'name'           => 'draft',
					'formnovalidate' => 'formnovalidate',
					'data-target'    => $form_slug,
					'data-status'    => 'draft',
				)
			);

			if ( $bf_draft_button ) {
				$form->addElement( $bf_draft_button );
			}
		}
	}

	$include_form_submit_button = apply_filters( 'buddyforms_include_form_submit_button', true, $form_slug, $form, $post_id );

	if ( $is_field_publish_enabled && $include_form_submit_button ) {
		$bf_publish_button_classes = 'bf-submit ' . $button_class;

		if ( ! empty( $form_type ) && $form_type === 'post' && ! $exist_field_status ) {
			$bf_button_text = ! empty( $bfdesign['submit_text'] ) ? $bfdesign['submit_text'] : __( 'Publish', 'buddyforms' );
		} else {
			$bf_button_text = ! empty( $bfdesign['submit_text'] ) ? $bfdesign['submit_text'] : __( 'Submit', 'buddyforms' );
		}

		$bf_submit_button = new Element_Button(
			$bf_button_text,
			'submit',
			array(
				'id'          => $form_slug,
				'class'       => $bf_publish_button_classes,
				'name'        => 'submitted',
				'data-target' => $form_slug,
				'data-status' => $form_status,
			)
		);

		$form->addElement( $bf_submit_button );
	}

	$form = apply_filters( 'buddyforms_create_edit_form_button', $form, $form_slug, $post_id );

	return $form;
}

if ( ! function_exists( 'buddyforms_show_error_messages' ) ) {
	// displays error messages from form submissions
	function buddyforms_show_error_messages() {
		$global_error    = ErrorHandler::get_instance();
		$global_bf_error = $global_error->get_global_error();
		if ( ! empty( $global_bf_error ) ) {
			if ( $global_bf_error->has_errors() ) {
				echo '<div class="bf-alert error">';
				/**
				 * @var string|int $code
				 * @var  BuddyForms_Error|WP_Error $error
				 */
				foreach ( $global_error->get_global_error()->errors as $code => $error ) {
					$message = $global_error->get_global_error()->get_error_message( $code );
					if ( is_array( $message ) ) {
						$message = $message[0];
					}
					echo '<span class="buddyforms_error" data-error-code="' . esc_attr( $code ) . '"><strong>' . esc_html__( 'Error', 'buddyforms' ) . '</strong>: ' . esc_html( $message ) . '</span><br/>';
				}
				echo '</div>';
			}
		}
	}
}

if ( ! function_exists( 'buddyforms_reset_password_errors' ) ) {
	// used for tracking error messages
	function buddyforms_reset_password_errors() {
		$global_error = ErrorHandler::get_instance();

		return $global_error->get_global_error();
	}
}

/**
 * Check whether the specified user has a given capability on a given site.
 *
 * @param int       $user_id
 * @param string    $capability Capability or role name.
 * @param string    $form_slug
 * @param array|int $args {
 *     Array of extra arguments applicable to the capability check.
 *
 * @return bool True if the user has the cap for the given parameters.
 * @since 2.5.0
 */
function bf_user_can( $user_id, $capability, $args = array(), $form_slug = '' ) {
	if ( ! empty( $form_slug ) ) {
		$switched = buddyforms_switch_to_form_blog( $form_slug );
	}

	$user = get_user_by( 'ID', $user_id );

	if ( ! $user || ! $user->exists() ) {
		return false;
	}

	$result = $user->has_cap( $capability );

	if ( ! empty( $switched ) ) {
		restore_current_blog();
	}

	return $result;
}

/**
 * Array of fields slug to exclude from the submission columns and email table
 *
 * since 2.5.0
 *
 * @return mixed|void
 */
function buddyforms_get_exclude_field_slugs() {
	return apply_filters( 'buddyforms_submission_exclude_columns', array( 'user_pass', 'captcha', 'html' ) );
}

/**
 * Sanitizes a slug for an element, replacing whitespace and a few other characters with dashes.
 *
 * @param string $slug The title to be sanitized.
 * @param string $context Optional. The operation for which the string is sanitized.
 *
 * @return string The sanitized title.
 * @since 2.5.6
 *
 * @see sanitize_title_with_dashes
 */
function buddyforms_sanitize_slug( $slug, $context = 'save' ) {
	$slug = wp_strip_all_tags( $slug );
	// Preserve escaped octets.
	$slug = preg_replace( '|%([a-fA-F0-9][a-fA-F0-9])|', '---$1---', $slug );
	// Remove percent signs that are not part of an octet.
	$slug = str_replace( '%', '', $slug );
	// Restore octets.
	$slug = preg_replace( '|---([a-fA-F0-9][a-fA-F0-9])---|', '%$1', $slug );

	// seems_utf8() is deprecated since WordPress 6.9; core's sanitize_title_with_dashes() uses wp_is_valid_utf8() now.
	if ( function_exists( 'wp_is_valid_utf8' ) ? wp_is_valid_utf8( $slug ) : seems_utf8( $slug ) ) {
		$slug = utf8_uri_encode( $slug, 200 );
	}

	if ( 'save' == $context ) {
		// Convert nbsp, ndash and mdash to hyphens
		$slug = str_replace( array( '%c2%a0', '%e2%80%93', '%e2%80%94' ), '-', $slug );
		// Convert nbsp, ndash and mdash HTML entities to hyphens
		$slug = str_replace( array( '&nbsp;', '&#160;', '&ndash;', '&#8211;', '&mdash;', '&#8212;' ), '-', $slug );
		// Convert forward slash to hyphen
		$slug = str_replace( '/', '-', $slug );

		// Strip these characters entirely
		$slug = str_replace(
			array(
				// soft hyphens
				'%c2%ad',
				// iexcl and iquest
				'%c2%a1',
				'%c2%bf',
				// angle quotes
				'%c2%ab',
				'%c2%bb',
				'%e2%80%b9',
				'%e2%80%ba',
				// curly quotes
				'%e2%80%98',
				'%e2%80%99',
				'%e2%80%9c',
				'%e2%80%9d',
				'%e2%80%9a',
				'%e2%80%9b',
				'%e2%80%9e',
				'%e2%80%9f',
				// copy, reg, deg, hellip and trade
				'%c2%a9',
				'%c2%ae',
				'%c2%b0',
				'%e2%80%a6',
				'%e2%84%a2',
				// acute accents
				'%c2%b4',
				'%cb%8a',
				'%cc%81',
				'%cd%81',
				// grave accent, macron, caron
				'%cc%80',
				'%cc%84',
				'%cc%8c',
			),
			'',
			$slug
		);

		// Convert times to x
		$slug = str_replace( '%c3%97', 'x', $slug );
	}

	$slug = preg_replace( '/&.+?;/', '', $slug ); // kill entities
	$slug = str_replace( '.', '-', $slug );

	$slug = preg_replace( '/[^%a-zA-Z0-9 _-]/', '', $slug );
	$slug = preg_replace( '/\s+/', '-', $slug );
	$slug = preg_replace( '|-+|', '-', $slug );
	$slug = trim( $slug, '-' );

	return $slug;
}

/**
 * Override the form_slug from the loop to get the correct base on the current post
 *
 * @param $form_slug
 * @param $post_id
 *
 * @return string
 *
 * @since 2.5.17
 */
function buddyforms_contact_author_loop_form_slug( $form_slug, $post_id ) {
	if ( ! empty( $post_id ) && function_exists( 'buddyforms_get_form_slug_by_post_id' ) ) {
		$form_slug = buddyforms_get_form_slug_by_post_id( $post_id );
	}

	return $form_slug;
}

add_filter( 'buddyforms_loop_form_slug', 'buddyforms_contact_author_loop_form_slug', 10, 2 );

/**
 * Enqueue buddyforms thickbox wrapper
 *
 * @since 2.5.19
 */
function buddyforms_add_bf_thickbox() {
	// `buddyforms-thickbox` depends on core `thickbox`, which pulls in the
	// matching script. Pull in the core stylesheet too so the modal renders.
	wp_enqueue_script( 'buddyforms-thickbox' );
	wp_enqueue_style( 'thickbox' );
}

add_filter( 'buddyforms_mail_to_before_send_notification', 'buddyforms_process_shortcode_notificate_to_attr', 10, 2 );
function buddyforms_process_shortcode_notificate_to_attr( $mail_to, $notification ) {

	if ( isset( $_POST['notificate_to'] ) && ! empty( $_POST['notificate_to'] ) ) {
		$notificate_to = sanitize_text_field( wp_unslash( $_POST['notificate_to'] ) );
		$notificate_to = trim( preg_replace( '/\s+/', '', $notificate_to ) );
		$notificate_to = explode( ',', $notificate_to );

		foreach ( $notificate_to as $value ) {
			$_notificate_to  = explode( '-', $value );
			$mail_trigger_id = $_notificate_to[0];
			$user_email      = sanitize_email( $_notificate_to[1] );

			// Check if mail_trigger_id match with current notification.
			if ( $notification['mail_trigger_id'] === $mail_trigger_id && is_email( $user_email ) ) {
				array_push( $mail_to, $user_email );
			}
		}
	}

	return $mail_to;
}

function buddyforms_add_safe_css_attributes( $atts ){
	$atts[] = 'display';
	$atts[] = 'visibility';
	return $atts;
 };
add_filter( 'safe_style_css', 'buddyforms_add_safe_css_attributes' );

function buddyforms_wp_kses_allowed_atts(){
	$allowed_tags = array(
		'div'      => array(
			'class'           => array(),
			'id'              => array(),
			'hidefocus'       => array(),
			'tabindex'        => array(),
			'role'            => array(),
			'style'           => array(),
			'action'          => array(),
			'page'            => array(),
			'aria-labelledby' => array(),
			'aria-haspopup'   => array(),
			'aria-pressed'    => array(),
			'aria-label'      => array(),
			'aria-level'      => array(),
			'aria-controls'   => array(),
			'aria-selected'   => array(),
			'aria-expanded'   => array(),
			'data-index'      => array(),
			'data-entry'      => array(),
			'data-dz-message' => array(),
			'data-type' => array(),
			'data-size' => array(),
			'data-theme' => array(),
			'data-element-slug' => array(),
			'data-sitekey' => array(),
		),
		'span'     => array(
			'class'                     => array(),
			'id'                        => array(),
			'dir'                       => array(),
			'style'                     => array(),
			'role'                      => array(),
			'aria-haspopup'             => array(),
			'aria-hidden'               => array(),
			'aria-expanded'             => array(),
			'aria-label'                => array(),
			'aria-disable'              => array(),
			'aria-labelledby'           => array(),
			'tabindex'                  => array(),
			'data'                      => array(),
			'data-tip'                  => array(),
			'data-dz-size'              => array(),
			'data-dz-name'              => array(),
			'data-dz-uploadprogress'    => array(),
			'data-dz-errormessage'      => array(),
			'data-select2-id'           => array(),
		),
		'strong'   => array(),
		'p'        => array(
			'class' => array(),
			'id'    => array(),
			'name'  => array(),
			'title' => array(),
		),
		'style'    => array(),
		'form'     => array(
			'class'      => array(),
			'name'       => array(),
			'id'         => array(),
			'action'     => array(),
			'method'     => array(),
			'novalidate' => array(),
			'target'     => array(),
		),
		'fieldset' => array(),
		'input'    => array(
			'class'               => array(),
			'id'                  => array(),
			'name'                => array(),
			'type'                => array(),
			'role'                => array(),
			'style'               => array(),
			'step'                => array(),
			'value'               => array(),
			'field-id'            => array(),
			'field_id'            => array(),
			'required'            => array(),
			'checked'             => array(),
			'tabindex'            => array(),
			'pattern'             => array(),
			'placeholder'         => array(),
			'autocomplete'        => array(),
			'autocorrect'         => array(),
			'autocapitalize'      => array(),
			'spellcheck'          => array(),
			'frontend_reset'      => array(),
			'size'                => array(),
			'aria'                => array(),
			'aria-invalid'        => array(),
			'data'                => array(),
			'data-form'           => array(),
			'data-rule-minlength' => array(),
			'data-rule-maxlength' => array(),
			'placeholder'         => array(),
			'aria-autocomplete' => array(),
			'data-rule-upload-required' => array(),
			'data-msg-upload-required'  => array(),
			'data-rule-featured-image-error'  => array(),
			'upload_error_validation_message'  => array(),
			'data-type' => array(),
			'data-size' => array(),
			'data-theme' => array(),
			'data-element-slug' => array(),
			'data-sitekey' => array(),
		),
		'select'    => array(
			'class'               => array(),
			'id'                  => array(),
			'name'                => array(),
			'type'                => array(),
			'hidden'              => array(),
			'multiple'            => array(),
			'style'               => array(),
			'value'               => array(),
			'tabindex'            => array(),
			'field-id'            => array(),
			'field_id'            => array(),
			'required'            => array(),
			'aria-hidden'         => array(),
			'data-form'           => array(),
			'data-action'         => array(),
			'data-exclude'        => array(),
			'data-sortable'       => array(),
			'data-rule-minlength' => array(),
			'data-rule-maxlength' => array(),
			'data-placeholder'    => array(),
			'placeholder'         => array(),
			'data-select2-id'     => array(),
			// Read by add-on form builder scripts (ACF Field group select).
			'data-field_id'       => array(),
		),
		'option'    => array(
			'class'               => array(),
			'id'                  => array(),
			'name'                => array(),
			'type'                => array(),
			'style'               => array(),
			'value'               => array(),
			'field-id'            => array(),
			'field_id'            => array(),
			'data-form'           => array(),
			'data-country'        => array(),
			'data-rule-minlength' => array(),
			'data-rule-maxlength' => array(),
			'data-unique' => array(),
			'placeholder'         => array(),
			'selected'            => array(),
		),
		'optgroup'    => array(
			'class'               => array(),
			'id'                  => array(),
			'name'                => array(),
			'label'                => array(),
			'style'               => array(),
			'value'               => array(),
			'field-id'            => array(),
			'field_id'            => array(),
			'selected'            => array(),
		),
		'label'    => array(
			'for'      => array(),
			'id'       => array(),
			'class'    => array(),
			'style'    => array(),
			'data'     => array(),
			'data-tip' => array(),
		),
		'link'     => array(
			'class' => array(),
			'id'    => array(),
			'rel'   => array(),
			'href'  => array(),
			'media' => array(),
		),
		'a'        => array(
			'class'            => array(),
			'id'               => array(),
			'style'            => array(),
			'target'           => array(),
			'href'             => array(),
			'name'             => array(),
			'title'            => array(),
			'type'             => array(),
			'tabindex'         => array(),
			'data'             => array(),
			'data-toggle'      => array(),
			'data-type'        => array(),
			'data-row'         => array(),
			'data-gdpr-type'   => array(),
			'data-form-slug'   => array(),
			'onclick'          => array(),
			// File field: delete link of an attached file (media-uploader.js).
			'data-slug'        => array(),
			'data-tip'         => array(),
		),
		'button'   => array(
			'class'             => array(),
			'id'                => array(),
			'type'              => array(),
			'name'              => array(),
			'disabled'          => array(),
			'data-editor'       => array(),
			'data-wp-editor-id' => array(),
			'data-target'       => array(),
			'data-status'       => array(),
			'data-template'     => array(),
			'data-type'         => array(),
			'onclick'           => array(),
			'tabindex'          => array(),
			'role'              => array(),
			'field-id'          => array(),
			'field_id'          => array(),
			'accepted_files'    => array(),
			'onclick'           => array(),
			// File field: "Attach File" button read by media-uploader.js.
			'data-form'         => array(),
			'data-slug'         => array(),
			'data-multiple'     => array(),
			'data-allowed_type' => array(),
			'data-library_type' => array(),
			'data-choose'       => array(),
			'data-update'       => array(),
			'data-delete'       => array(),
			'data-text'         => array(),
		),
		'i' => array(
			'class' => array(),
			'id'    => array(),
			'name'  => array(),
		),
		'abbr' => array(
			'class' => array(),
			'id'    => array(),
			'name'  => array(),
			'title' => array(),
		),
		'iframe' => array(
			'id'                => array(),
			'allowtransparency' => array(),
			'title'             => array(),
			'style'             => array(),
			'frameborder'       => array(),
		),
		'textarea' => array(
			'id'                  => array(),
			'class'               => array(),
			'name'                => array(),
			'style'               => array(),
			'placeholder'         => array(),
			'data-form'           => array(),
			'data-rule-minlength' => array(),
			'data-rule-maxlength' => array(),
			'rows'                => array(),
			'required'            => array(),
			'autocomplete'        => array(),
			'cols'                => array(),
			'aria-hidden'         => array(),
		),
		'img' => array(
			'id'                => array(),
			'src'               => array(),
			'alt'               => array(),
			'data-dz-thumbnail' => array(),
		),
		'svg' => array(
			'width'   => array(),
			'height'  => array(),
			'alt'     => array(),
			'viewBox' => array(),
		),
		'small' => array(
			'class'   => array(),
			'id'      => array(),
			'style'   => array(),
			'name'    => array(),
		),
		'ul' => array(
			'class'            => array(),
			'id'               => array(),
			'style'            => array(),
			'name'             => array(),
			'role'             => array(),
			'tabindex'         => array(),
			'aria-controls'    => array(),
			'aria-labelledby'  => array(),
			'aria-selected'    => array(),
			'aria-expanded'    => array(),
		),
		'li' => array(
			'class'            => array(),
			'id'               => array(),
			'style'            => array(),
			'name'             => array(),
			'role'             => array(),
			'tabindex'         => array(),
			'aria-controls'    => array(),
			'aria-labelledby'  => array(),
			'aria-selected'    => array(),
			'aria-expanded'    => array(),
			'data-field-id'    => array(),
			// File field: attached file entry read by media-uploader.js.
			'data-attachment_id' => array(),
		),
		'table' => array(
			'class'   => array(),
			'id'      => array(),
			'style'   => array(),
			'name'    => array(),
		),
		'tbody' => array(
			'class'   => array(),
			'id'      => array(),
			'style'   => array(),
			'name'    => array(),
		),
		'tr' => array(
			'class'   => array(),
			'id'      => array(),
			'style'   => array(),
			'name'    => array(),
		),
		'td' => array(
			'class'            => array(),
			'id'               => array(),
			'style'            => array(),
			'name'             => array(),
			'role'             => array(),
			'tabindex'         => array(),
			'colspan'         => array(),
		),
		'thead' => array(
			'class'            => array(),
			'id'               => array(),
			'style'            => array(),
			'name'             => array(),
			'role'             => array(),
			'tabindex'         => array(),
		),
		'th' => array(
			'class'            => array(),
			'id'               => array(),
			'style'            => array(),
			'name'             => array(),
			'role'             => array(),
			'tabindex'         => array(),
			'colspan'         => array(),
		),
		 'tfoot' => array(
			'class'            => array(),
			'id'               => array(),
			'style'            => array(),
			'name'             => array(),
			'role'             => array(),
			'tabindex'         => array(),
			'colspan'         => array(),
		),
		'style' => array(
			'type'            => array(),
		),
		'h1' => array(
			'class'            => array(),
			'id'               => array(),
			'style'            => array(),
			'name'             => array(),
		),
		'h2' => array(
			'class'            => array(),
			'id'               => array(),
			'style'            => array(),
			'name'             => array(),
		),
		'h3' => array(
			'class'            => array(),
			'id'               => array(),
			'style'            => array(),
			'name'             => array(),
		),
		'h4' => array(
			'class'            => array(),
			'id'               => array(),
			'style'            => array(),
			'name'             => array(),
		),
		'h5' => array(
			'class'            => array(),
			'id'               => array(),
			'style'            => array(),
			'name'             => array(),
		),
		'strong' => array(
		),
		'br' => array(),
		'b' => array(
			'class'            => array(),
			'id'               => array(),
			'style'            => array(),
			'name'             => array(),
		),
		'script' => array(
			'src' => array()
		),
	);
	return $allowed_tags;
}

/**
 * Allowed HTML for markup built from shortcode and block attributes (login form, navigation
 * links). Same as buddyforms_wp_kses_allowed_atts() without script tags and event handler
 * attributes: the full form render needs those (reCAPTCHA, upload button), these outputs do not.
 *
 * @return array
 */
function buddyforms_wp_kses_allowed_shortcode_atts() {
	$allowed_tags = buddyforms_wp_kses_allowed_atts();

	unset( $allowed_tags['script'] );

	foreach ( $allowed_tags as $tag => $attributes ) {
		if ( ! is_array( $attributes ) ) {
			continue;
		}
		foreach ( array_keys( $attributes ) as $attribute ) {
			if ( 0 === stripos( $attribute, 'on' ) ) {
				unset( $allowed_tags[ $tag ][ $attribute ] );
			}
		}
	}

	return apply_filters( 'buddyforms_wp_kses_allowed_shortcode_atts', $allowed_tags );
}
