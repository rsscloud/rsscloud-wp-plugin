<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
function rsscloud_hub_process_notification_request( ) {
	$challenge = null;
	// Get the current set of notifications
	$notify = rsscloud_get_hub_notifications( );
	if ( empty( $notify ) )
		$notify = array( );

	// Must provide at least one URL to get notifications about
	if ( empty( $_POST['url1'] ) || !is_string( $_POST['url1'] ) )
		rsscloud_notify_result( 'false', 'No feed for url1.' );

	// Only support http-post
	$protocol = 'http-post';
	if ( !empty( $_POST['protocol'] ) && strtolower( $_POST['protocol'] ) !== 'http-post' ) {
		do_action( 'rsscloud_protocol_not_post' );
		rsscloud_notify_result( 'false', 'Only http-post notifications are supported at this time.' );
	}

	// Assume port 80
	$port = 80;
	if ( !empty( $_POST['port'] ) )
		$port = (int) $_POST['port'];

	// Path is required
	if ( empty( $_POST['path'] ) )
		rsscloud_notify_result( 'false', 'No path provided.' );

	$path = str_replace( '@', '', sanitize_text_field( wp_unslash( $_POST['path'] ) ) );
	if ( '' === $path )
		rsscloud_notify_result( 'false', 'Invalid path provided.' );

	if ( $path[0] != '/' )
		$path = '/' . $path;

	// Figure out what the blog and notification URLs are
	$rss2_url = get_bloginfo( 'rss2_url' );
	if ( defined( 'RSSCLOUD_FEED_URL' ) )
		$rss2_url = RSSCLOUD_FEED_URL;

	if ( empty( $_POST['domain'] ) && empty( $_SERVER['REMOTE_ADDR'] ) )
		rsscloud_notify_result( 'false', 'No domain provided and REMOTE_ADDR is not available.' );

	$scheme = ( 443 === $port ) ? 'https://' : 'http://';

	if ( !empty( $_POST['domain'] ) ) {
		$domain = str_replace( '@', '', sanitize_text_field( wp_unslash( $_POST['domain'] ) ) );
		$notify_url = $domain . ':' . $port . $path;
		if ( false === strpos( $notify_url, '://' ) )
			$notify_url = $scheme . $notify_url;

		$challenge = rsscloud_generate_challenge( );

		$result = wp_safe_remote_get( $notify_url . '?url=' . esc_url_raw( wp_unslash( $_POST['url1'] ) ) . '&challenge=' . $challenge, array( 'method' => 'GET', 'timeout' => RSSCLOUD_HTTP_TIMEOUT, 'user-agent' => RSSCLOUD_USER_AGENT, 'port' => $port, ) );
	} else {
		$notify_url = $_SERVER['REMOTE_ADDR'] . ':' . $port . $path;
		if ( false === strpos( $notify_url, '://' ) )
			$notify_url = $scheme . $notify_url;

		$result = wp_safe_remote_post( $notify_url, array( 'method' => 'POST', 'timeout' => RSSCLOUD_HTTP_TIMEOUT, 'user-agent' => RSSCLOUD_USER_AGENT, 'port' => $port, 'body' => array( 'url' => esc_url_raw( wp_unslash( $_POST['url1'] ) ) ) ) );
	}

	if ( is_wp_error( $result ) )
		rsscloud_notify_result( 'false', 'Error testing notification URL : ' . $result->get_error_message() );

	$status_code = (int) $result['response']['code'];

	if ( $status_code < 200 || $status_code > 299 )
		rsscloud_notify_result( 'false', 'Error testing notification URL.  The URL returned HTTP status code: ' . $result['response']['code'] . ' - ' . $result['response']['message'] . '.' );

	// challenge must match for domain requests
	if ( !empty( $_POST['domain'] ) ) {
		if ( empty( $result['body'] ) || $result['body'] != $challenge )
			rsscloud_notify_result( 'false', 'The response body did not match the challenge string' );

	}

	// Passed all the tests, add this to the list of notifications for
	foreach ( $_POST as $key => $feed_url ) {
		if ( !preg_match( '|url\d+|', $key ) )
			continue;

		if ( !is_string( $feed_url ) )
			rsscloud_notify_result( 'false', "You can only request updates for {$rss2_url}" );

		$feed_url = esc_url_raw( wp_unslash( $feed_url ) );

		// Only allow requests for the RSS2 posts feed
		if ( $feed_url != $rss2_url )
			rsscloud_notify_result( 'false', "You can only request updates for {$rss2_url}" );

		$notify[$feed_url][$notify_url]['protocol'] = $protocol;
		$notify[$feed_url][$notify_url]['status'] = 'active';
		$notify[$feed_url][$notify_url]['failure_count'] = 0;
	}

	do_action( 'rsscloud_add_notify_subscription' );

	rsscloud_update_hub_notifications( $notify );
	rsscloud_notify_result( 'true', 'Registration successful.' );
} // function rsscloud_hub_notify
