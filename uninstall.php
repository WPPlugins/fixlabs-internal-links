<?php
/**
 * Uninstall: remove settings and the index. Links already added to posts stay,
 * because they are normal links in your content.
 *
 * @package FixLabs_Internal_Links
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'fxil_settings' );
delete_option( 'fxil_index_gen' );
foreach ( array( '_fxil_idx', '_fxil_v', '_fxil_added', '_fxil_ignore' ) as $fxil_key ) {
	delete_post_meta_by_key( $fxil_key );
}
