<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/*
Plugin Name: RSS Cloud
Plugin URI:
Description: Ping RSS Cloud servers
Version: 0.5.1
Author: Joseph Scott
Author URI: http://josephscott.org/
 */

// Uncomment this to not use cron to send out notifications
# define( 'RSSCLOUD_NOTIFICATIONS_INSTANT', true );

if ( !defined( 'RSSCLOUD_USER_AGENT' ) )
	define( 'RSSCLOUD_USER_AGENT', 'WordPress/RSSCloud 0.5.1' );

if ( !defined( 'RSSCLOUD_MAX_FAILURES' ) )
	define( 'RSSCLOUD_MAX_FAILURES', 5 );

if ( !defined( 'RSSCLOUD_HTTP_TIMEOUT' ) )
	define( 'RSSCLOUD_HTTP_TIMEOUT', 3 );

if ( !defined( 'RSSCLOUD_SOURCE_NS' ) )
	define( 'RSSCLOUD_SOURCE_NS', 'https://source.scripting.com/' );

require dirname( __FILE__ ) . '/data-storage.php';

if ( !function_exists( 'rsscloud_hub_process_notification_request' ) )
	require dirname( __FILE__ ) . '/notification-request.php';

if ( !function_exists( 'rsscloud_schedule_post_notifications' ) )
	require dirname( __FILE__ ) . '/schedule-post-notifications.php';

if ( !function_exists( 'rsscloud_send_post_notifications' ) )
	require dirname( __FILE__ ) . '/send-post-notifications.php';

add_filter( 'query_vars', 'rsscloud_query_vars' );
function rsscloud_query_vars( $vars ) {
	$vars[] = 'rsscloud';
	return $vars;
}

add_action( 'parse_request', 'rsscloud_parse_request' );
function rsscloud_parse_request( $wp ) {
	if ( array_key_exists( 'rsscloud', $wp->query_vars ) ) {
		if ( $wp->query_vars['rsscloud'] == 'notify' )
			rsscloud_hub_process_notification_request( );

		exit;
	}
}

if ( !function_exists( 'rsscloud_notify_result' ) ) {
function rsscloud_notify_result( $success, $msg ) {
	$success = wp_strip_all_tags( $success );
	$success = ent2ncr( $success );
	$success = esc_html( $success );

	$msg = wp_strip_all_tags( $msg );
	$msg = ent2ncr( $msg );
	$msg = esc_html( $msg );

	header( 'Content-Type: text/xml' );
	echo "<?xml version='1.0'?>\n";
	echo "<notifyResult success='{$success}' msg='{$msg}' />\n";
	exit;
}
}

add_action( 'rss2_head', 'rsscloud_add_rss_cloud_element' );
function rsscloud_add_rss_cloud_element( ) {
	if ( !is_feed() ) {
		return;
	}

	$notify_url = get_option( 'home' ) . '/?rsscloud=notify';

	$cloud = parse_url( $notify_url );

	$cloud['port'] = isset( $cloud['port'] ) ? (int) $cloud['port'] : 80;

	$cloud['path']	.= "?{$cloud['query']}";

	$cloud['host']	= strtolower( $cloud['host'] );

	echo "<cloud domain='" . esc_attr( $cloud['host'] ) . "' port='" . esc_attr( $cloud['port'] ) . "'";
	echo " path='" . esc_attr( $cloud['path'] ) . "' registerProcedure=''";
	echo " protocol='http-post' />";
	echo "\n";

	// Newer feed readers use source:cloud, which carries the full notification
	// URL and so can advertise https where the cloud element above cannot.
	// The namespace is declared on the element rather than via the rss2_ns
	// action: declaring it here scopes it to this element, so another plugin
	// binding the source prefix on the rss tag can neither collide with this
	// declaration nor rebind the prefix out from under it.
	echo "<source:cloud xmlns:source='" . esc_attr( RSSCLOUD_SOURCE_NS ) . "'>";
	echo esc_url( $notify_url );
	echo '</source:cloud>';
	echo "\n";
}

function rsscloud_generate_challenge( $length = 30 ) {
    $chars = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
    $chars_length = strlen( $chars );

    $string = '';
	if ( function_exists( 'openssl_random_pseudo_bytes' ) ) {
		$string = bin2hex( openssl_random_pseudo_bytes( $length / 2 ) );
	} else {
	    for ( $i = 0; $i < $length; $i++ ) {
			$string .= $chars[wp_rand( 0, $chars_length - 1)];
		}
	}

    return $string;
}
