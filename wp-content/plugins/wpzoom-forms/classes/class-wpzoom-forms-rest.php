<?php
/**
 * REST API for the new form builder.
 *
 * Namespace: wpzf/v1
 *
 *   GET    /forms                        list forms (id, title, modified, status, submissions)
 *   POST   /forms                        create new form (returns id)
 *   GET    /forms/<id>                   read full form (schema + meta)
 *   PUT    /forms/<id>                   update schema, settings, title
 *   DELETE /forms/<id>                   trash form
 *   POST   /forms/<id>/duplicate         duplicate a form
 *
 * Builder endpoints require edit_posts; per-form endpoints check the
 * form's own edit_post / delete_post capability (see check_form_cap()).
 *
 * @package WPZOOM_Forms
 */

defined( 'ABSPATH' ) || exit;

class WPZOOM_Forms_REST {

	const NAMESPACE_V1 = 'wpzf/v1';

	public function register() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_filter( 'rest_prepare_wpzf-form', array( $this, 'hide_form_meta' ), 10, 2 );
	}

	/**
	 * Keep form meta out of the core posts route (/wp/v2/wpzf-form) for anyone
	 * who cannot edit the form.
	 *
	 * The meta holds the notification settings (recipient email, subject,
	 * messages) and the form schema. It is registered with show_in_rest, and
	 * core returns registered meta to everyone who can read the post, which for
	 * a published form includes logged out visitors. The meta auth_callback
	 * only guards writes. This applies the same rule as check_read_form().
	 *
	 * @param WP_REST_Response $response The response for one form.
	 * @param WP_Post          $post     The form.
	 * @return WP_REST_Response
	 */
	public function hide_form_meta( $response, $post ) {
		if ( ! ( $response instanceof WP_REST_Response ) || ! ( $post instanceof WP_Post ) ) {
			return $response;
		}
		if ( current_user_can( 'edit_post', $post->ID ) ) {
			return $response;
		}

		$data = $response->get_data();
		if ( is_array( $data ) && array_key_exists( 'meta', $data ) ) {
			unset( $data['meta'] );
			$response->set_data( $data );
		}

		return $response;
	}

	public function register_routes() {
		register_rest_route( self::NAMESPACE_V1, '/forms', array(
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_forms' ),
				'permission_callback' => array( $this, 'check_manage' ),
			),
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_form' ),
				'permission_callback' => array( $this, 'check_create' ),
				'args'                => array(
					'title' => array( 'type' => 'string', 'required' => false ),
				),
			),
		) );

		register_rest_route( self::NAMESPACE_V1, '/forms/(?P<id>\d+)', array(
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'read_form' ),
				'permission_callback' => array( $this, 'check_read_form' ),
			),
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => array( $this, 'update_form' ),
				'permission_callback' => array( $this, 'check_update_form' ),
			),
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'delete_form' ),
				'permission_callback' => array( $this, 'check_delete_form' ),
			),
		) );

		register_rest_route( self::NAMESPACE_V1, '/forms/(?P<id>\d+)/duplicate', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'duplicate_form' ),
			'permission_callback' => array( $this, 'check_duplicate_form' ),
		) );

		register_rest_route( self::NAMESPACE_V1, '/field-types', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( $this, 'field_types' ),
			'permission_callback' => array( $this, 'check_manage' ),
		) );

		register_rest_route( self::NAMESPACE_V1, '/templates', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( $this, 'list_templates' ),
			'permission_callback' => array( $this, 'check_manage' ),
		) );

		register_rest_route( self::NAMESPACE_V1, '/option-lists', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( $this, 'option_lists' ),
			'permission_callback' => array( $this, 'check_manage' ),
		) );
	}

	/**
	 * Return summaries of all prebuilt form templates, including a v2 schema
	 * preview computed by parsing the template's block markup through the
	 * Migration helper. This lets the builder render a live preview of the
	 * form before the user commits to creating it.
	 */
	public function list_templates() {
		$templates = WPZOOM_Forms_Templates::all();
		if ( empty( $templates ) ) return rest_ensure_response( array() );

		$out = array();
		foreach ( $templates as $t ) {
			$is_pro = ! empty( $t['is_pro'] );
			$out[] = array(
				'id'     => isset( $t['id'] ) ? $t['id'] : '',
				'name'   => isset( $t['name'] ) ? $t['name'] : '',
				'desc'   => isset( $t['desc'] ) ? $t['desc'] : '',
				'icon'   => isset( $t['icon'] ) ? $t['icon'] : '',
				'isPro'  => $is_pro,
				// PRO templates have no markup in the free build, so skip the schema cost.
				'schema' => $is_pro ? null : $this->schema_for_template( $t ),
			);
		}
		return rest_ensure_response( $out );
	}

	/**
	 * Compile a v2 schema preview for a template without persisting anything.
	 */
	private function schema_for_template( $template ) {
		$content = isset( $template['content'] ) ? $template['content'] : '';
		return WPZOOM_Forms_Migration::build_from_content( $content );
	}

	/** Predefined option-list packs (countries, US states). */
	public function option_lists() {
		return rest_ensure_response( WPZOOM_Forms_Option_Lists::all() );
	}

	/** Builder-wide endpoints (list, field types, templates, option lists). */
	public function check_manage() {
		return current_user_can( 'edit_posts' );
	}

	/** New forms are published immediately, so creating one needs the publish capability. */
	public function check_create() {
		return current_user_can( $this->form_type_cap( 'publish_posts' ) );
	}

	/** The payload includes notification settings, so reading needs edit rights on that form. */
	public function check_read_form( $req ) {
		return $this->check_form_cap( $req, 'edit_post' );
	}

	/** Saving always publishes the form (see update_form()). */
	public function check_update_form( $req ) {
		return $this->check_form_cap( $req, 'edit_post' ) && current_user_can( $this->form_type_cap( 'publish_posts' ) );
	}

	public function check_delete_form( $req ) {
		return $this->check_form_cap( $req, 'delete_post' );
	}

	/** Duplicating copies the source's settings into a new published form. */
	public function check_duplicate_form( $req ) {
		return $this->check_form_cap( $req, 'edit_post' ) && current_user_can( $this->form_type_cap( 'publish_posts' ) );
	}

	/**
	 * Per-form check via the post's meta capability, so WordPress decides
	 * ownership (edit_others_posts, edit_published_posts, etc.).
	 */
	private function check_form_cap( $req, $cap ) {
		$post = get_post( (int) $req['id'] );
		if ( ! $post || $post->post_type !== 'wpzf-form' ) {
			// Let the callback return its 404, but only to builder users.
			return current_user_can( 'edit_posts' );
		}
		return current_user_can( $cap, $post->ID );
	}

	private function form_type_cap( $cap ) {
		$type = get_post_type_object( 'wpzf-form' );
		return ( $type && isset( $type->cap->$cap ) ) ? $type->cap->$cap : $cap;
	}

	public function field_types() {
		return rest_ensure_response( WPZOOM_Forms_Schema::field_types() );
	}

	public function list_forms( $req ) {
		$args = array(
			'post_type'      => 'wpzf-form',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => 200,
			'orderby'        => 'modified',
			'order'          => 'DESC',
			'no_found_rows'  => true,
		);
		// Users who can't edit others' forms only see their own.
		if ( ! current_user_can( $this->form_type_cap( 'edit_others_posts' ) ) ) {
			$args['author'] = get_current_user_id();
		}
		$q = new WP_Query( $args );
		$items = array();
		foreach ( $q->posts as $p ) {
			$items[] = $this->summary( $p );
		}
		return rest_ensure_response( $items );
	}

	private function submission_count( $form_id ) {
		$q = new WP_Query( array(
			'post_type'      => 'wpzf-submission',
			'posts_per_page' => 1,
			'post_status'    => array( 'publish', 'spam' ),
			'meta_query'     => array(
				array( 'key' => '_wpzf_form_id', 'value' => (int) $form_id ),
			),
			'fields'         => 'ids',
		) );
		return (int) $q->found_posts;
	}

	private function summary( $p ) {
		return array(
			'id'           => $p->ID,
			'title'        => get_the_title( $p ),
			'status'       => $p->post_status,
			'modified'     => mysql2date( 'c', $p->post_modified_gmt ?: $p->post_modified, false ),
			'submissions'  => $this->submission_count( $p->ID ),
			'editUrl'      => admin_url( 'admin.php?page=wpzf-form-builder&id=' . $p->ID ),
			'shortcode'    => '[wpzf_form id="' . $p->ID . '"]',
		);
	}

	public function create_form( $req ) {
		$title    = $req->get_param( 'title' );
		$template = $req->get_param( 'template' );

		// If a template id is given, prefer its name for the post title.
		$template_data = null;
		if ( $template ) {
			$template_data = WPZOOM_Forms_Templates::get( $template );
			if ( $template_data && ! empty( $template_data['is_pro'] ) ) {
				return new WP_Error( 'wpzf_pro_only', __( 'This template is only available in WPZOOM Forms PRO.', 'wpzoom-forms' ), array( 'status' => 402 ) );
			}
			if ( $template_data && empty( $title ) ) {
				$title = $template_data['name'];
			}
		}

		if ( empty( $title ) ) $title = __( 'New Form', 'wpzoom-forms' );

		$post_content = $template_data ? $template_data['content'] : '';

		$id = wp_insert_post( array(
			'post_type'    => 'wpzf-form',
			'post_status'  => 'publish',
			'post_title'   => sanitize_text_field( $title ),
			'post_content' => $post_content,
		) );

		if ( is_wp_error( $id ) || $id === 0 ) {
			return new WP_Error( 'wpzf_create_failed', __( 'Could not create form.', 'wpzoom-forms' ), array( 'status' => 500 ) );
		}

		// If template content was supplied, convert it (block markup) to v2 schema.
		if ( $template_data ) {
			$schema = WPZOOM_Forms_Migration::build_from_post_content( $id );
			WPZOOM_Forms_Schema::save_for_form( $id, $schema );
		} else {
			// Blank form: keep the default settings but start with an empty canvas.
			$schema           = WPZOOM_Forms_Schema::defaults();
			$schema['fields'] = array();
			WPZOOM_Forms_Schema::save_for_form( $id, $schema );
		}

		update_post_meta( $id, '_form_method', 'combined' );
		update_post_meta( $id, '_form_email', get_option( 'admin_email' ) );
		update_post_meta( $id, '_form_subject', __( 'New Form Submission', 'wpzoom-forms' ) );
		update_post_meta( $id, '_form_success_message', __( "Thanks! We've received your submission.", 'wpzoom-forms' ) );
		update_post_meta( $id, '_form_failure_message', __( 'Sorry, something went wrong. Please try again.', 'wpzoom-forms' ) );

		return rest_ensure_response( $this->read_form_payload( $id ) );
	}

	public function read_form( $req ) {
		$id = (int) $req['id'];
		$post = get_post( $id );
		if ( ! $post || $post->post_type !== 'wpzf-form' ) {
			return new WP_Error( 'wpzf_not_found', __( 'Form not found.', 'wpzoom-forms' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( $this->read_form_payload( $id ) );
	}

	private function read_form_payload( $id ) {
		$schema = WPZOOM_Forms_Schema::get_for_form( $id );
		if ( $schema === null ) {
			// Build schema in memory for the builder UI — do not persist. Schema is
			// only written to postmeta when the user explicitly clicks Save.
			$schema = WPZOOM_Forms_Migration::build_from_post_content( $id );
		}

		$post = get_post( $id );
		return array(
			'id'        => $id,
			'title'     => get_the_title( $post ),
			'status'    => $post->post_status,
			'modified'  => mysql2date( 'c', $post->post_modified_gmt ?: $post->post_modified, false ),
			'editUrl'   => admin_url( 'admin.php?page=wpzf-form-builder&id=' . $id ),
			'shortcode' => '[wpzf_form id="' . $id . '"]',
			'schema'    => $schema,
			'notifications' => array(
				'method'           => get_post_meta( $id, '_form_method', true ) ?: 'combined',
				'email'            => get_post_meta( $id, '_form_email', true ),
				'subject'          => get_post_meta( $id, '_form_subject', true ),
				'successMessage'   => get_post_meta( $id, '_form_success_message', true ),
				'failureMessage'   => get_post_meta( $id, '_form_failure_message', true ),
			),
			'submissions' => $this->submission_count( $id ),
		);
	}

	public function update_form( $req ) {
		$id = (int) $req['id'];
		$post = get_post( $id );
		if ( ! $post || $post->post_type !== 'wpzf-form' ) {
			return new WP_Error( 'wpzf_not_found', __( 'Form not found.', 'wpzoom-forms' ), array( 'status' => 404 ) );
		}

		$body = $req->get_json_params();
		if ( ! is_array( $body ) ) $body = $req->get_params();

		// The v2 builder has no draft concept — every Save publishes the form.
		// This also rescues legacy drafts left over from the pre-2.0 editor,
		// which otherwise have no way back to "publish" (and won't render on the frontend).
		if ( ! in_array( $post->post_status, array( 'publish', 'trash' ), true ) ) {
			wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
		}

		// Update title
		if ( isset( $body['title'] ) ) {
			wp_update_post( array(
				'ID'         => $id,
				'post_title' => sanitize_text_field( wp_unslash( $body['title'] ) ),
			) );
		}

		// Update schema (fields + form settings)
		if ( isset( $body['schema'] ) ) {
			WPZOOM_Forms_Schema::save_for_form( $id, $body['schema'] );
		}

		// Update notification settings
		if ( isset( $body['notifications'] ) && is_array( $body['notifications'] ) ) {
			$n = $body['notifications'];
			if ( isset( $n['method'] ) ) {
				$method = sanitize_key( $n['method'] );
				if ( ! in_array( $method, array( 'email', 'db', 'combined' ), true ) ) $method = 'combined';
				update_post_meta( $id, '_form_method', $method );
			}
			if ( isset( $n['email'] ) ) {
				$email = sanitize_email( wp_unslash( $n['email'] ) );
				update_post_meta( $id, '_form_email', $email );
			}
			if ( isset( $n['subject'] ) ) {
				update_post_meta( $id, '_form_subject', sanitize_text_field( wp_unslash( $n['subject'] ) ) );
			}
			if ( isset( $n['successMessage'] ) ) {
				update_post_meta( $id, '_form_success_message', sanitize_text_field( wp_unslash( $n['successMessage'] ) ) );
			}
			if ( isset( $n['failureMessage'] ) ) {
				update_post_meta( $id, '_form_failure_message', sanitize_text_field( wp_unslash( $n['failureMessage'] ) ) );
			}
		}

		return rest_ensure_response( $this->read_form_payload( $id ) );
	}

	public function delete_form( $req ) {
		$id = (int) $req['id'];
		$post = get_post( $id );
		if ( ! $post || $post->post_type !== 'wpzf-form' ) {
			return new WP_Error( 'wpzf_not_found', __( 'Form not found.', 'wpzoom-forms' ), array( 'status' => 404 ) );
		}
		$force = (bool) $req->get_param( 'force' );
		$result = $force ? wp_delete_post( $id, true ) : wp_trash_post( $id );
		if ( ! $result ) {
			return new WP_Error( 'wpzf_delete_failed', __( 'Could not delete form.', 'wpzoom-forms' ), array( 'status' => 500 ) );
		}
		return rest_ensure_response( array( 'deleted' => true, 'id' => $id ) );
	}

	public function duplicate_form( $req ) {
		$src_id = (int) $req['id'];
		$src = get_post( $src_id );
		if ( ! $src || $src->post_type !== 'wpzf-form' ) {
			return new WP_Error( 'wpzf_not_found', __( 'Form not found.', 'wpzoom-forms' ), array( 'status' => 404 ) );
		}

		$new_id = wp_insert_post( array(
			'post_type'    => 'wpzf-form',
			'post_status'  => 'publish',
			/* translators: %s: original form title */
			'post_title'   => sprintf( __( '%s (Copy)', 'wpzoom-forms' ), get_the_title( $src ) ),
			'post_content' => $src->post_content,
		) );

		if ( is_wp_error( $new_id ) || $new_id === 0 ) {
			return new WP_Error( 'wpzf_dup_failed', __( 'Could not duplicate form.', 'wpzoom-forms' ), array( 'status' => 500 ) );
		}

		// Copy all relevant meta.
		foreach ( array( WPZOOM_Forms_Schema::META_KEY, '_form_method', '_form_email', '_form_subject', '_form_success_message', '_form_failure_message' ) as $key ) {
			$val = get_post_meta( $src_id, $key, true );
			if ( $val !== '' ) update_post_meta( $new_id, $key, $val );
		}

		// If src had no schema, migrate first then copy.
		if ( ! WPZOOM_Forms_Schema::form_has_schema( $new_id ) ) {
			WPZOOM_Forms_Migration::migrate( $new_id );
		}

		return rest_ensure_response( $this->read_form_payload( $new_id ) );
	}
}
