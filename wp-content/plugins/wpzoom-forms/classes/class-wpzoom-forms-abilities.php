<?php
/**
 * WordPress abilities (WordPress 6.9+ Abilities API) for WPZOOM Forms, so AI assistants connected through any MCP
 * connector that runs abilities (WPZOOM AI Connect and others) can read forms, read entries when the site owner
 * allows it, and change a form's notification settings when the site owner allows it.
 *
 * Creating forms is not here: WPZOOM AI Connect registers wpzoom/create-form.
 *
 * Switches (Forms > Settings > AI), both off by default:
 * - "Let AI change forms" (wpzf_ai_write): wpzoom-forms/update-form-notifications.
 * - "Let AI read form entries" (wpzf_ai_read_entries): wpzoom-forms/list-entries. Entries hold visitors' personal
 *   data; IP address and user agent are never returned.
 *
 * @package WPZOOM_Forms
 * @since   2.0.14
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPZOOM_Forms_Abilities {

	const FORM_TYPE       = 'wpzf-form';
	const SUBMISSION_TYPE = 'wpzf-submission';

	public static function init() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ), 5 );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
	}

	public static function register_category() {
		if ( wp_has_ability_category( 'wpzoom' ) ) {
			return;
		}
		wp_register_ability_category(
			'wpzoom',
			array(
				'label'       => __( 'WPZOOM', 'wpzoom-forms' ),
				'description' => __( 'Read and change content and settings of WPZOOM themes and plugins.', 'wpzoom-forms' ),
			)
		);
	}

	/** Ability meta in the WPZOOM framework's shape. */
	private static function meta( $readonly, $idempotent, $destructive = false ) {
		return array(
			'public'       => true,
			'show_in_rest' => true,
			'annotations'  => array(
				'readonly'    => $readonly,
				'destructive' => $destructive,
				'idempotent'  => $idempotent,
			),
			'mcp'          => array( 'public' => true ),
			'source'       => 'wpzoom-forms',
		);
	}

	/** A capability of a post type, falling back to the generic name. */
	private static function type_cap( $post_type, $cap ) {
		$type = get_post_type_object( $post_type );
		return ( $type && isset( $type->cap->$cap ) ) ? $type->cap->$cap : $cap;
	}

	/** The form id from an ability input. */
	private static function form_id( $input ) {
		return is_array( $input ) && isset( $input['form_id'] ) ? absint( $input['form_id'] ) : 0;
	}

	/** Whether the current user may edit the form in the input (the same check as the builder's REST API). */
	public static function can_edit_form( $input ) {
		$post = get_post( self::form_id( $input ) );
		if ( ! $post || self::FORM_TYPE !== $post->post_type ) {
			// Let execute return "not found", but only to users who can use the builder.
			return current_user_can( 'edit_posts' );
		}
		return current_user_can( 'edit_post', $post->ID );
	}

	public static function register() {
		$object = array(
			'type'                 => 'object',
			'additionalProperties' => true,
		);
		$form_id = array(
			'type'        => 'integer',
			'minimum'     => 1,
			'description' => __( 'Form ID, from wpzoom-forms/list-forms.', 'wpzoom-forms' ),
		);

		wp_register_ability(
			'wpzoom-forms/list-forms',
			array(
				'label'               => __( 'List forms', 'wpzoom-forms' ),
				'description'         => __( 'Lists WPZOOM Forms forms with ID, title, status, number of fields, number of entries, last change, shortcode and builder link. Filter with "search". Use the IDs with wpzoom-forms/get-form.', 'wpzoom-forms' ),
				'category'            => 'wpzoom',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'search' => array(
							'type'        => 'string',
							'description' => __( 'Only forms whose title contains this text.', 'wpzoom-forms' ),
						),
						'limit'  => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 50,
						),
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'output_schema'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'total' => array( 'type' => 'integer' ),
						'forms' => array(
							'type'  => 'array',
							'items' => $object,
						),
					),
					'additionalProperties' => true,
				),
				'execute_callback'    => array( __CLASS__, 'list_forms' ),
				'permission_callback' => static function () {
					return current_user_can( 'edit_posts' );
				},
				'meta'                => self::meta( true, true ),
			)
		);

		wp_register_ability(
			'wpzoom-forms/get-form',
			array(
				'label'               => __( 'Get a form', 'wpzoom-forms' ),
				'description'         => __( 'One form in full: its fields (type, label, required, options), submit button text, and notification settings (where emails go, email subject, success and error messages), plus the block and shortcode to embed it.', 'wpzoom-forms' ),
				'category'            => 'wpzoom',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array( 'form_id' => $form_id ),
					'required'             => array( 'form_id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => $object,
				'execute_callback'    => array( __CLASS__, 'get_form' ),
				'permission_callback' => array( __CLASS__, 'can_edit_form' ),
				'meta'                => self::meta( true, true ),
			)
		);

		wp_register_ability(
			'wpzoom-forms/list-entries',
			array(
				'label'               => __( 'List form entries', 'wpzoom-forms' ),
				'description'         => __( 'The submissions forms received, newest first: entry ID, form, date and the visitor\'s answers by field label. Filter by form_id and by date with "since" (YYYY-MM-DD). Works only when the site owner turned on "Let AI read form entries" in Forms > Settings > AI. Entries are personal data: use them for the task at hand only.', 'wpzoom-forms' ),
				'category'            => 'wpzoom',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'form_id'      => array_merge( $form_id, array( 'description' => __( 'Only entries of this form.', 'wpzoom-forms' ) ) ),
						'since'        => array(
							'type'        => 'string',
							'description' => __( 'Only entries from this day on, YYYY-MM-DD.', 'wpzoom-forms' ),
						),
						'include_spam' => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => __( 'Also return entries marked as spam.', 'wpzoom-forms' ),
						),
						'limit'        => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 50,
							'default' => 20,
						),
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'output_schema'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'total'   => array( 'type' => 'integer' ),
						'entries' => array(
							'type'  => 'array',
							'items' => $object,
						),
					),
					'additionalProperties' => true,
				),
				'execute_callback'    => array( __CLASS__, 'list_entries' ),
				'permission_callback' => static function () {
					if ( ! WPZOOM_Forms_AI::entries_enabled() ) {
						return new WP_Error(
							'wpzoom_forms_entries_off',
							__( 'Reading form entries is turned off. The site owner can allow it in WordPress under Forms > Settings > AI, "Let AI read form entries".', 'wpzoom-forms' ),
							array( 'status' => 403 )
						);
					}
					// The Submissions screen is limited to users who can edit others' posts (see the post type).
					return current_user_can( self::type_cap( self::SUBMISSION_TYPE, 'edit_posts' ) );
				},
				'meta'                => self::meta( true, true ),
			)
		);

		wp_register_ability(
			'wpzoom-forms/update-form-notifications',
			array(
				'label'               => __( 'Update form notifications', 'wpzoom-forms' ),
				'description'         => __( 'Changes where a form\'s emails go and what the visitor sees: recipient_email, subject, success_message, error_message. Send only what changes. Returns the values before and after. Works only when the site owner turned on "Let AI change forms" in Forms > Settings > AI. Live immediately, so confirm with the user first.', 'wpzoom-forms' ),
				'category'            => 'wpzoom',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'form_id'         => $form_id,
						'recipient_email' => array(
							'type'        => 'string',
							'format'      => 'email',
							'description' => __( 'Where submissions are emailed.', 'wpzoom-forms' ),
						),
						'subject'         => array(
							'type'        => 'string',
							'description' => __( 'Subject of the notification email.', 'wpzoom-forms' ),
						),
						'success_message' => array(
							'type'        => 'string',
							'description' => __( 'Shown to the visitor after a successful submission.', 'wpzoom-forms' ),
						),
						'error_message'   => array(
							'type'        => 'string',
							'description' => __( 'Shown to the visitor when sending fails.', 'wpzoom-forms' ),
						),
					),
					'required'             => array( 'form_id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => $object,
				'execute_callback'    => array( __CLASS__, 'update_form_notifications' ),
				'permission_callback' => static function ( $input = null ) {
					if ( ! WPZOOM_Forms_AI::write_enabled() ) {
						return new WP_Error(
							'wpzoom_forms_write_off',
							__( 'Changing forms is turned off. The site owner can allow it in WordPress under Forms > Settings > AI, "Let AI change forms".', 'wpzoom-forms' ),
							array( 'status' => 403 )
						);
					}
					return self::can_edit_form( $input );
				},
				'meta'                => self::meta( false, true ),
			)
		);
	}

	/* ---------- callbacks ---------- */

	/** Number of entries a form received (not spam). */
	private static function entry_count( $form_id ) {
		$q = new WP_Query(
			array(
				'post_type'      => self::SUBMISSION_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => '_wpzf_form_id',
						'value' => (int) $form_id,
					),
				),
			)
		);
		return (int) $q->found_posts;
	}

	/** A post date as ISO 8601, from the GMT column, or the local one where GMT is empty (drafts). */
	private static function iso_date( $gmt, $local ) {
		return mysql2date( 'c', $gmt && '0000-00-00 00:00:00' !== $gmt ? $gmt : $local, false );
	}

	/** The form's schema (fields and settings), built in memory for forms not yet saved in the new builder. */
	private static function schema( $form_id ) {
		$schema = WPZOOM_Forms_Schema::get_for_form( $form_id );
		if ( null === $schema && class_exists( 'WPZOOM_Forms_Migration' ) ) {
			$schema = WPZOOM_Forms_Migration::build_from_post_content( $form_id );
		}
		return is_array( $schema ) ? $schema : array();
	}

	public static function list_forms( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		$args  = array(
			'post_type'      => self::FORM_TYPE,
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => isset( $input['limit'] ) ? max( 1, min( 100, (int) $input['limit'] ) ) : 50,
			'orderby'        => 'modified',
			'order'          => 'DESC',
		);
		if ( ! empty( $input['search'] ) ) {
			$args['s'] = sanitize_text_field( $input['search'] );
		}
		// Users who can't edit others' forms see only their own, as in the builder.
		if ( ! current_user_can( self::type_cap( self::FORM_TYPE, 'edit_others_posts' ) ) ) {
			$args['author'] = get_current_user_id();
		}
		$q     = new WP_Query( $args );
		$forms = array();
		foreach ( $q->posts as $post ) {
			$schema  = self::schema( $post->ID );
			$forms[] = array(
				'id'        => $post->ID,
				'title'     => get_the_title( $post ),
				'status'    => $post->post_status,
				'fields'    => isset( $schema['fields'] ) ? count( $schema['fields'] ) : 0,
				'entries'   => self::entry_count( $post->ID ),
				'modified'  => self::iso_date( $post->post_modified_gmt, $post->post_modified ),
				'shortcode' => '[wpzf_form id="' . $post->ID . '"]',
				'edit_url'  => admin_url( 'admin.php?page=wpzf-form-builder&id=' . $post->ID ),
			);
		}
		return array(
			'total' => (int) $q->found_posts,
			'forms' => $forms,
		);
	}

	public static function get_form( $input = null ) {
		$id   = self::form_id( $input );
		$post = get_post( $id );
		if ( ! $post || self::FORM_TYPE !== $post->post_type ) {
			return new WP_Error( 'wpzoom_forms_not_found', __( 'Form not found.', 'wpzoom-forms' ), array( 'status' => 404 ) );
		}
		$schema = self::schema( $id );
		$fields = array();
		foreach ( isset( $schema['fields'] ) ? (array) $schema['fields'] : array() as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$item = array(
				'id'       => isset( $field['id'] ) ? $field['id'] : '',
				'type'     => isset( $field['type'] ) ? $field['type'] : '',
				'label'    => isset( $field['label'] ) ? $field['label'] : '',
				'required' => ! empty( $field['required'] ),
			);
			foreach ( array( 'placeholder', 'help', 'width' ) as $key ) {
				if ( ! empty( $field[ $key ] ) ) {
					$item[ $key ] = $field[ $key ];
				}
			}
			if ( ! empty( $field['options'] ) && is_array( $field['options'] ) ) {
				$item['options'] = array_values(
					array_map(
						static function ( $option ) {
							return is_array( $option ) && isset( $option['label'] ) ? $option['label'] : (string) $option;
						},
						$field['options']
					)
				);
			}
			if ( ! empty( $field['isReplyTo'] ) ) {
				$item['is_reply_to'] = true;
			}
			if ( ! empty( $field['isSubject'] ) ) {
				$item['is_subject'] = true;
			}
			$fields[] = $item;
		}
		$method = get_post_meta( $id, '_form_method', true );
		return array(
			'id'            => $id,
			'title'         => get_the_title( $post ),
			'status'        => $post->post_status,
			'fields'        => $fields,
			'submit_label'  => isset( $schema['settings']['submitLabel'] ) ? $schema['settings']['submitLabel'] : '',
			'notifications' => array(
				'method'          => $method ? $method : 'combined',
				'recipient_email' => (string) get_post_meta( $id, '_form_email', true ),
				'subject'         => (string) get_post_meta( $id, '_form_subject', true ),
				'success_message' => (string) get_post_meta( $id, '_form_success_message', true ),
				'error_message'   => (string) get_post_meta( $id, '_form_failure_message', true ),
			),
			'entries'       => self::entry_count( $id ),
			'embed_block'   => sprintf( '<!-- wp:wpzoom-forms/form-block {"formId":"%d","align":"none"} /-->', $id ),
			'shortcode'     => '[wpzf_form id="' . $id . '"]',
			'edit_url'      => admin_url( 'admin.php?page=wpzf-form-builder&id=' . $id ),
		);
	}

	public static function list_entries( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		$args  = array(
			'post_type'      => self::SUBMISSION_TYPE,
			'post_status'    => empty( $input['include_spam'] ) ? array( 'publish' ) : array( 'publish', 'spam' ),
			'posts_per_page' => isset( $input['limit'] ) ? max( 1, min( 50, (int) $input['limit'] ) ) : 20,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);
		$form_id = self::form_id( $input );
		if ( $form_id ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'   => '_wpzf_form_id',
					'value' => $form_id,
				),
			);
		}
		if ( ! empty( $input['since'] ) ) {
			$since = strtotime( (string) $input['since'] );
			if ( false === $since ) {
				return new WP_Error( 'wpzoom_forms_bad_date', __( 'Send "since" as a date, YYYY-MM-DD.', 'wpzoom-forms' ) );
			}
			$args['date_query'] = array(
				array(
					'after'     => gmdate( 'Y-m-d', $since ),
					'inclusive' => true,
				),
			);
		}
		$q       = new WP_Query( $args );
		$entries = array();
		$titles  = array();
		foreach ( $q->posts as $post ) {
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}
			$entry_form = (int) get_post_meta( $post->ID, '_wpzf_form_id', true );
			if ( ! isset( $titles[ $entry_form ] ) ) {
				$titles[ $entry_form ] = $entry_form ? get_the_title( $entry_form ) : '';
			}
			// Only the visitor's answers. The stored IP address, user agent and referrer (_wpzf_meta) stay out.
			$answers = array();
			$fields  = get_post_meta( $post->ID, '_wpzf_fields', true );
			foreach ( is_array( $fields ) ? $fields : array() as $label => $value ) {
				$answers[ (string) $label ] = is_array( $value ) ? implode( ', ', array_map( 'strval', $value ) ) : (string) $value;
			}
			$entries[] = array(
				'id'         => $post->ID,
				'form_id'    => $entry_form,
				'form_title' => $titles[ $entry_form ],
				'date'       => self::iso_date( $post->post_date_gmt, $post->post_date ),
				'status'     => $post->post_status,
				'answers'    => (object) $answers,
			);
		}
		return array(
			'total'   => (int) $q->found_posts,
			'entries' => $entries,
		);
	}

	public static function update_form_notifications( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		$id    = self::form_id( $input );
		$post  = get_post( $id );
		if ( ! $post || self::FORM_TYPE !== $post->post_type ) {
			return new WP_Error( 'wpzoom_forms_not_found', __( 'Form not found.', 'wpzoom-forms' ), array( 'status' => 404 ) );
		}
		$map     = array(
			'recipient_email' => '_form_email',
			'subject'         => '_form_subject',
			'success_message' => '_form_success_message',
			'error_message'   => '_form_failure_message',
		);
		$changes = array();
		foreach ( $map as $key => $meta_key ) {
			if ( ! isset( $input[ $key ] ) ) {
				continue;
			}
			if ( 'recipient_email' === $key ) {
				$value = sanitize_email( (string) $input[ $key ] );
				if ( '' === $value || ! is_email( $value ) ) {
					return new WP_Error( 'wpzoom_forms_bad_email', __( 'recipient_email is not a valid email address.', 'wpzoom-forms' ) );
				}
			} else {
				$value = sanitize_text_field( (string) $input[ $key ] );
			}
			$changes[ $key ] = array( $meta_key, $value );
		}
		if ( ! $changes ) {
			return new WP_Error( 'wpzoom_forms_nothing_to_change', __( 'Send at least one of recipient_email, subject, success_message, error_message.', 'wpzoom-forms' ) );
		}
		$updated = array();
		foreach ( $changes as $key => $change ) {
			$before = (string) get_post_meta( $id, $change[0], true );
			update_post_meta( $id, $change[0], $change[1] );
			$updated[ $key ] = array(
				'before' => $before,
				'after'  => $change[1],
			);
		}
		return array(
			'id'       => $id,
			'title'    => get_the_title( $post ),
			'updated'  => $updated,
			'edit_url' => admin_url( 'admin.php?page=wpzf-form-builder&id=' . $id ),
		);
	}
}

WPZOOM_Forms_Abilities::init();
