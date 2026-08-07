<?php
/**
 * Tests for main plugin functions.
 *
 * @package Rsscloud
 */

class RsscloudTest extends WP_UnitTestCase {

	public function test_generate_challenge_returns_string_of_expected_length() {
		$challenge = rsscloud_generate_challenge();

		$this->assertIsString( $challenge );
		$this->assertSame( 30, strlen( $challenge ) );
	}

	public function test_generate_challenge_respects_custom_length() {
		$this->assertSame( 50, strlen( rsscloud_generate_challenge( 50 ) ) );
	}

	public function test_generate_challenge_returns_unique_values() {
		$first  = rsscloud_generate_challenge();
		$second = rsscloud_generate_challenge();

		$this->assertNotSame( $first, $second );
	}

	public function test_query_vars_adds_rsscloud() {
		$vars   = array( 'existing_var' );
		$result = rsscloud_query_vars( $vars );

		$this->assertContains( 'existing_var', $result );
		$this->assertContains( 'rsscloud', $result );
	}

	public function test_add_rss_cloud_element_returns_early_when_not_feed() {
		ob_start();
		rsscloud_add_rss_cloud_element();
		$output = ob_get_clean();

		$this->assertEmpty( $output );
	}

	public function test_add_rss_cloud_element_outputs_cloud_tag_on_feed() {
		$this->go_to( get_feed_link( 'rss2' ) );

		ob_start();
		rsscloud_add_rss_cloud_element();
		$output = ob_get_clean();

		$this->assertStringContainsString( '<cloud ', $output );
		$this->assertStringContainsString( "protocol='http-post'", $output );
		$this->assertStringContainsString( 'rsscloud=notify', $output );
	}

	public function test_add_rss_cloud_element_uses_correct_domain() {
		$this->go_to( get_feed_link( 'rss2' ) );

		ob_start();
		rsscloud_add_rss_cloud_element();
		$output = ob_get_clean();

		$home = wp_parse_url( get_option( 'home' ) );
		$this->assertStringContainsString( "domain='" . $home['host'] . "'", $output );
	}

	public function test_add_rss_cloud_element_uses_port_from_home_url() {
		$this->go_to( get_feed_link( 'rss2' ) );

		ob_start();
		rsscloud_add_rss_cloud_element();
		$output = ob_get_clean();

		$home = wp_parse_url( get_option( 'home' ) );
		$port = ! empty( $home['port'] ) ? (int) $home['port'] : 80;
		$this->assertStringContainsString( "port='" . $port . "'", $output );
	}

	public function test_add_rss_cloud_element_escapes_attribute_values() {
		$this->go_to( get_feed_link( 'rss2' ) );

		// Override home AFTER go_to so is_feed() still works.
		add_filter(
			'option_home',
			function () {
				return 'http://example.com:8080/path?a=1&b=2';
			}
		);

		ob_start();
		rsscloud_add_rss_cloud_element();
		$output = ob_get_clean();

		// With proper escaping, '&' in attribute values should become '&amp;'.
		$this->assertStringNotContainsString( '&b=2', $output,
			'Attribute values must be escaped; raw & should not appear' );
		$this->assertStringContainsString( '&amp;', $output,
			'Attribute values should use esc_attr() which converts & to &amp;' );
	}

	public function test_add_rss_cloud_element_outputs_source_cloud_tag() {
		$this->go_to( get_feed_link( 'rss2' ) );

		ob_start();
		rsscloud_add_rss_cloud_element();
		$output = ob_get_clean();

		$this->assertStringContainsString( '<source:cloud ', $output );
		$this->assertStringContainsString( '</source:cloud>', $output );
		$this->assertStringContainsString( 'rsscloud=notify', $output );
	}

	public function test_source_cloud_declares_namespace_on_the_element() {
		$this->go_to( get_feed_link( 'rss2' ) );

		ob_start();
		rsscloud_add_rss_cloud_element();
		$output = ob_get_clean();

		// The namespace must be declared on the element itself, not left to
		// the rss2_ns action, so another plugin binding the source prefix on
		// the rss tag cannot collide with it or rebind it.
		$this->assertStringContainsString(
			"xmlns:source='https://source.scripting.com/'",
			$output,
			'source:cloud must carry its own namespace declaration'
		);
	}

	public function test_source_cloud_uses_full_url_with_site_scheme() {
		$this->go_to( get_feed_link( 'rss2' ) );

		// Override home AFTER go_to so is_feed() still works.
		add_filter(
			'option_home',
			function () {
				return 'https://secure.example.com';
			}
		);

		ob_start();
		rsscloud_add_rss_cloud_element();
		$output = ob_get_clean();

		// The point of source:cloud: it carries the https endpoint that the
		// port-80 / http-post cloud element above cannot express.
		$this->assertStringContainsString(
			'>https://secure.example.com/?rsscloud=notify</source:cloud>',
			$output
		);

		// The classic cloud element must stay on port 80 / http-post for
		// older readers such as FeedLand.
		$this->assertStringContainsString( "port='80'", $output );
		$this->assertStringContainsString( "protocol='http-post'", $output );
	}

	public function test_source_cloud_url_is_escaped() {
		$this->go_to( get_feed_link( 'rss2' ) );

		add_filter(
			'option_home',
			function () {
				return 'https://example.com/path?a=1&b=2';
			}
		);

		ob_start();
		rsscloud_add_rss_cloud_element();
		$output = ob_get_clean();

		// Raw & is not well-formed XML in element content.
		$this->assertStringNotContainsString( '&b=2', $output,
			'source:cloud URL must be escaped; raw & should not appear' );
	}

	public function test_feed_with_source_cloud_is_well_formed_xml() {
		$this->go_to( get_feed_link( 'rss2' ) );

		ob_start();
		rsscloud_add_rss_cloud_element();
		$output = ob_get_clean();

		// Wrap the fragment the way feed-rss2.php does, including another
		// plugin binding the source prefix to a DIFFERENT uri on the rss tag,
		// and confirm the result still parses and resolves correctly.
		$xml = '<?xml version="1.0"?>'
			. '<rss version="2.0" xmlns:source="https://example.invalid/other/">'
			. '<channel><title>t</title>' . $output . '</channel></rss>';

		$prev = libxml_use_internal_errors( true );
		libxml_clear_errors();
		$doc = simplexml_load_string( $xml );
		$errors = libxml_get_errors();
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );

		$this->assertNotFalse( $doc, 'Feed fragment must be well-formed XML' );
		$this->assertEmpty( $errors, 'Feed fragment must parse without XML errors' );

		// The inline declaration must win over the rss tag's binding.
		$source = $doc->channel->children( 'https://source.scripting.com/' );
		$this->assertNotEmpty(
			(string) $source->cloud,
			'source:cloud must resolve to the scripting.com namespace, not the rss tag binding'
		);
		$this->assertStringContainsString( 'rsscloud=notify', (string) $source->cloud );
	}

	public function test_parse_request_does_nothing_without_rsscloud_var() {
		$wp             = new stdClass();
		$wp->query_vars = array( 'p' => '1' );

		// Should return without calling exit or any notification processing.
		rsscloud_parse_request( $wp );

		// If we reach this point, the function returned normally.
		$this->assertTrue( true );
	}
}
