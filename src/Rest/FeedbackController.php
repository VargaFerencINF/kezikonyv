<?php
/**
 * REST endpoints of the doc page: helpful vote, vote message, help form.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Rest;

use Flexium\Docs\Content\PostTypes;
use Flexium\Docs\Contracts\Service;
use Flexium\Docs\Content\Relations;
use Flexium\Docs\Data\Feedback;
use Flexium\Docs\Front\View;
use Flexium\Docs\Settings\Settings;
use WP_Error;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Public endpoints (anonymous visitors), so every route checks:
 * - a `fx_docs_feedback` nonce (filter `fx_docs_feedback_require_nonce`);
 * - that the doc is published and the component is on for its KB;
 * - a per-visitor rate limit (transient, filter `fx_docs_rate_limit`).
 *
 * Routes (namespace flexium-docs/v1):
 * - POST /feedback                 { doc_id, vote: yes|no, nonce } → { id, token, counts }
 * - POST /feedback/{id}/message    { token, message, nonce }       → { saved }
 * - POST /help                     { doc_id, name, email, message, website (honeypot), nonce } → { sent, message }
 */
final class FeedbackController implements Service {

	public const NAMESPACE    = 'flexium-docs/v1';
	public const NONCE_ACTION = 'fx_docs_feedback';

	/**
	 * Vote storage.
	 *
	 * @var Feedback
	 */
	private Feedback $feedback;

	/**
	 * Relations resolver.
	 *
	 * @var Relations
	 */
	private Relations $relations;

	/**
	 * View data (component switches).
	 *
	 * @var View
	 */
	private View $view;

	/**
	 * Global settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @param Feedback  $feedback  Vote storage.
	 * @param Relations $relations Relations resolver.
	 * @param View      $view      View data.
	 * @param Settings  $settings  Global settings.
	 */
	public function __construct( Feedback $feedback, Relations $relations, View $view, Settings $settings ) {
		$this->feedback  = $feedback;
		$this->relations = $relations;
		$this->view      = $view;
		$this->settings  = $settings;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Registers the routes.
	 */
	public function routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/feedback',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'vote' ),
				'permission_callback' => array( $this, 'check_nonce' ),
				'args'                => array(
					'doc_id' => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
					'vote'   => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => array( 'yes', 'no' ),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/feedback/(?P<id>\d+)/message',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'message' ),
				'permission_callback' => array( $this, 'check_nonce' ),
				'args'                => array(
					'id'      => array(
						'type'     => 'integer',
						'required' => true,
					),
					'token'   => array(
						'type'     => 'string',
						'required' => true,
					),
					'message' => array(
						'type'      => 'string',
						'required'  => true,
						'minLength' => 1,
						'maxLength' => 1000,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/help',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'help' ),
				'permission_callback' => array( $this, 'check_nonce' ),
				'args'                => array(
					'doc_id'  => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
					'name'    => array(
						'type'     => 'string',
						'required' => true,
					),
					'email'   => array(
						'type'     => 'string',
						'required' => true,
					),
					'message' => array(
						'type'     => 'string',
						'required' => true,
					),
					'website' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
	}

	/**
	 * Permission callback: public routes guarded by a nonce printed on the
	 * doc page. Cached pages older than the nonce lifetime fail here; sites
	 * with long page caching can turn the check off with
	 * `fx_docs_feedback_require_nonce` (rate limit and dedupe still apply).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function check_nonce( WP_REST_Request $request ) {
		/**
		 * Filters whether the public feedback routes require the page nonce.
		 *
		 * @param bool            $require Default true.
		 * @param WP_REST_Request $request Request.
		 */
		if ( ! apply_filters( 'fx_docs_feedback_require_nonce', true, $request ) ) {
			return true;
		}

		$nonce = (string) $request->get_param( 'nonce' );
		if ( '' !== $nonce && false !== wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return true;
		}

		return new WP_Error( 'fx_docs_bad_nonce', __( 'The page has expired. Please reload it and try again.', 'flexium-docs' ), array( 'status' => 403 ) );
	}

	/**
	 * POST /feedback.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function vote( WP_REST_Request $request ) {
		$doc = $this->doc( (int) $request['doc_id'], 'feedback' );
		if ( $doc instanceof WP_Error ) {
			return $doc;
		}

		$visitor = $this->visitor_hash();
		$limited = $this->rate_limited( 'vote', $visitor, 30 );
		if ( null !== $limited ) {
			return $limited;
		}

		if ( $this->feedback->has_voted( $doc->ID, $visitor ) ) {
			return new WP_Error( 'fx_docs_already_voted', __( 'You have already rated this article.', 'flexium-docs' ), array( 'status' => 409 ) );
		}

		$helpful = 'yes' === $request['vote'];
		$kb      = $this->relations->doc_url_kb( $doc );
		$id      = $this->feedback->add_vote( $doc->ID, null !== $kb ? $kb->term_id : 0, $helpful, $visitor );
		if ( 0 === $id ) {
			return new WP_Error( 'fx_docs_vote_failed', __( 'Something went wrong. Please try again later.', 'flexium-docs' ), array( 'status' => 500 ) );
		}

		/**
		 * Fires after a helpful vote was stored.
		 *
		 * @param int     $id      Feedback row id.
		 * @param WP_Post $doc     Doc.
		 * @param bool    $helpful Vote.
		 */
		do_action( 'fx_docs_feedback_vote', $id, $doc, $helpful );

		return new WP_REST_Response(
			array(
				'id'     => $id,
				'token'  => $this->token( $id, $visitor ),
				'counts' => $this->feedback->counts( $doc->ID ),
			),
			201
		);
	}

	/**
	 * POST /feedback/{id}/message.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function message( WP_REST_Request $request ) {
		$id      = (int) $request['id'];
		$visitor = $this->visitor_hash();
		$row     = $this->feedback->get( $id );

		if ( null === $row || ! hash_equals( $this->token( $id, (string) $row['visitor_hash'] ), (string) $request['token'] ) ) {
			return new WP_Error( 'fx_docs_bad_token', __( 'Something went wrong. Please try again later.', 'flexium-docs' ), array( 'status' => 403 ) );
		}

		$limited = $this->rate_limited( 'message', $visitor, 10 );
		if ( null !== $limited ) {
			return $limited;
		}

		$message = trim( sanitize_textarea_field( (string) $request['message'] ) );
		if ( '' === $message ) {
			return new WP_Error( 'fx_docs_empty_message', __( 'Please write a message.', 'flexium-docs' ), array( 'status' => 400 ) );
		}

		if ( ! $this->feedback->add_message( $id, mb_substr( $message, 0, 1000 ) ) ) {
			return new WP_Error( 'fx_docs_message_exists', __( 'You have already sent a message about this article.', 'flexium-docs' ), array( 'status' => 409 ) );
		}

		/**
		 * Fires after a vote message was stored.
		 *
		 * @param int    $id      Feedback row id.
		 * @param string $message Message.
		 */
		do_action( 'fx_docs_feedback_message', $id, $message );

		return new WP_REST_Response( array( 'saved' => true ), 200 );
	}

	/**
	 * POST /help: "Need more help?" form, sent as e-mail.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function help( WP_REST_Request $request ) {
		$doc = $this->doc( (int) $request['doc_id'], 'help_form' );
		if ( $doc instanceof WP_Error ) {
			return $doc;
		}

		$thanks = __( 'Thank you, we have received your message and will get back to you soon.', 'flexium-docs' );

		// Honeypot filled: pretend success, send nothing.
		if ( '' !== trim( (string) $request['website'] ) ) {
			return new WP_REST_Response(
				array(
					'sent'    => true,
					'message' => $thanks,
				),
				200
			);
		}

		$name    = trim( sanitize_text_field( (string) $request['name'] ) );
		$email   = sanitize_email( (string) $request['email'] );
		$message = trim( sanitize_textarea_field( (string) $request['message'] ) );

		$errors = array();
		if ( '' === $name || mb_strlen( $name ) > 100 ) {
			$errors['name'] = __( 'Please enter your name.', 'flexium-docs' );
		}
		if ( ! is_email( $email ) ) {
			$errors['email'] = __( 'Please enter a valid e-mail address.', 'flexium-docs' );
		}
		if ( mb_strlen( $message ) < 5 || mb_strlen( $message ) > 5000 ) {
			$errors['message'] = __( 'Please write a message (5 to 5000 characters).', 'flexium-docs' );
		}
		if ( array() !== $errors ) {
			return new WP_Error(
				'fx_docs_invalid_help',
				implode( ' ', $errors ),
				array(
					'status' => 400,
					'fields' => $errors,
				)
			);
		}

		$limited = $this->rate_limited( 'help', $this->visitor_hash(), 5 );
		if ( null !== $limited ) {
			return $limited;
		}

		$recipient = (string) $this->settings->get( 'help_email', '' );
		if ( ! is_email( $recipient ) ) {
			$recipient = (string) get_option( 'admin_email' );
		}

		$site = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$mail = array(
			/**
			 * Filters the recipient of the help form.
			 *
			 * @param string  $recipient E-mail address.
			 * @param WP_Post $doc       Doc the form was sent from.
			 */
			'to'      => (string) apply_filters( 'fx_docs_help_recipient', $recipient, $doc ),
			/* translators: 1: site name, 2: doc title. */
			'subject' => sprintf( __( '[%1$s] Help request: %2$s', 'flexium-docs' ), $site, wp_specialchars_decode( get_the_title( $doc ), ENT_QUOTES ) ),
			'message' => implode(
				"\n",
				array(
					/* translators: %s: visitor name. */
					sprintf( __( 'Name: %s', 'flexium-docs' ), $name ),
					/* translators: %s: visitor e-mail. */
					sprintf( __( 'E-mail: %s', 'flexium-docs' ), $email ),
					/* translators: %s: doc URL. */
					sprintf( __( 'Article: %s', 'flexium-docs' ), get_permalink( $doc ) ),
					'',
					$message,
				)
			),
			'headers' => array( sprintf( 'Reply-To: %s <%s>', str_replace( array( '"', '<', '>', ',' ), '', $name ), $email ) ),
		);

		/**
		 * Filters the help form e-mail (wp_mail arguments).
		 *
		 * @param array{to: string, subject: string, message: string, headers: string[]} $mail Mail.
		 * @param WP_Post                                                                 $doc  Doc.
		 * @param array{name: string, email: string, message: string}                     $data Submitted data.
		 */
		$mail = (array) apply_filters(
			'fx_docs_help_mail',
			$mail,
			$doc,
			array(
				'name'    => $name,
				'email'   => $email,
				'message' => $message,
			)
		);

		if ( ! wp_mail( $mail['to'], $mail['subject'], $mail['message'], $mail['headers'] ) ) {
			return new WP_Error( 'fx_docs_mail_failed', __( 'The message could not be sent. Please try again later.', 'flexium-docs' ), array( 'status' => 500 ) );
		}

		/**
		 * Fires after a help form e-mail was sent.
		 *
		 * @param WP_Post              $doc  Doc.
		 * @param array<string, mixed> $mail Mail arguments.
		 */
		do_action( 'fx_docs_help_request_sent', $doc, $mail );

		return new WP_REST_Response(
			array(
				'sent'    => true,
				'message' => $thanks,
			),
			200
		);
	}

	/*
	 * ------------------------------------------------------------------
	 * Helpers
	 * ------------------------------------------------------------------
	 */

	/**
	 * A published doc whose KB has the component on.
	 *
	 * @param int    $doc_id    Doc id.
	 * @param string $component Component key.
	 * @return WP_Post|WP_Error
	 */
	private function doc( int $doc_id, string $component ) {
		$doc = get_post( $doc_id );
		if ( ! $doc instanceof WP_Post || PostTypes::POST_TYPE !== $doc->post_type || 'publish' !== $doc->post_status || post_password_required( $doc ) ) {
			return new WP_Error( 'fx_docs_no_doc', __( 'Article not found.', 'flexium-docs' ), array( 'status' => 404 ) );
		}

		if ( ! $this->view->component( $component, $this->relations->doc_url_kb( $doc ) ) ) {
			return new WP_Error( 'fx_docs_disabled', __( 'This feature is turned off.', 'flexium-docs' ), array( 'status' => 403 ) );
		}

		return $doc;
	}

	/**
	 * Salted hash of the visitor (IP + user agent); raw values are never stored.
	 */
	private function visitor_hash(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

		/**
		 * Filters the visitor IP used for vote dedupe and rate limits (e.g. to
		 * read a trusted proxy header).
		 *
		 * @param string $ip REMOTE_ADDR.
		 */
		$ip = (string) apply_filters( 'fx_docs_visitor_ip', $ip );

		return hash_hmac( 'sha256', $ip . '|' . $ua, wp_salt( 'nonce' ) );
	}

	/**
	 * Token that lets the voter add a message to their own vote.
	 *
	 * @param int    $id           Row id.
	 * @param string $visitor_hash Visitor hash of the row.
	 */
	private function token( int $id, string $visitor_hash ): string {
		return hash_hmac( 'sha256', $id . '|' . $visitor_hash, wp_salt( 'auth' ) );
	}

	/**
	 * Counts a request; returns an error over the limit (per 10 minutes).
	 *
	 * @param string $action  Bucket: vote, message, help.
	 * @param string $visitor Visitor hash.
	 * @param int    $limit   Default limit.
	 */
	private function rate_limited( string $action, string $visitor, int $limit ): ?WP_Error {
		/**
		 * Filters the per-visitor request limit of a public route (per 10 minutes).
		 * 0 turns the limit off.
		 *
		 * @param int    $limit  Limit.
		 * @param string $action vote, message or help.
		 */
		$limit = (int) apply_filters( 'fx_docs_rate_limit', $limit, $action );
		if ( $limit <= 0 ) {
			return null;
		}

		$key   = 'fx_docs_rl_' . $action . '_' . substr( $visitor, 0, 32 );
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return new WP_Error( 'fx_docs_rate_limited', __( 'Too many requests. Please try again a little later.', 'flexium-docs' ), array( 'status' => 429 ) );
		}

		set_transient( $key, $count + 1, 10 * MINUTE_IN_SECONDS );

		return null;
	}
}
