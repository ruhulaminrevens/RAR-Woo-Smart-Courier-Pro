<?php
/**
 * One parcel event, one order status. Needs WordPress + WooCommerce:
 *   wp eval-file wp-content/plugins/rar-woo-smart-courier/tests/integration-return-status.php
 * Creates and deletes its own orders and restores the settings it changes.
 */
defined( 'ABSPATH' ) || exit( 1 );
add_filter( 'pre_wp_mail', '__return_false' );

$fail = 0;
$t    = function ( $name, $got, $want ) use ( &$fail ) {
	$ok = $got === $want;
	$fail += $ok ? 0 : 1;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . ( $ok ? '' : ' got ' . wp_json_encode( $got ) . ' want ' . wp_json_encode( $want ) ) . "\n";
};
$old_api = get_option( 'rwsc_api', null );
$old_set = get_option( 'rwsc_settings', null );
$api     = function ( array $v ) {
	update_option( 'rwsc_api', array_merge( (array) get_option( 'rwsc_api', array() ), $v ), false );
	$p = new ReflectionProperty( 'RWSC_Api_Settings', 'cache' );
	if ( PHP_VERSION_ID < 80100 ) {
		$p->setAccessible( true );
	}
	$p->setValue( null, null );
};
$statuses = array();
add_action( 'woocommerce_order_status_changed', function ( $id, $from, $to ) use ( &$statuses ) {
	$statuses[ $id ][] = $to;
}, 1, 3 );
$make = function () use ( &$statuses ) {
	$o = wc_create_order( array( 'status' => 'processing' ) );
	$o->set_payment_method( 'cod' );
	$o->save();
	RWSC_Shipments::update( $o, array( 'courier' => 'pathao', 'tracking' => 'T' . $o->get_id(), 'status' => 'booked' ), array( 'notify' => false, 'source' => 'api' ) );
	$statuses[ $o->get_id() ] = array();
	return $o;
};
$ids  = array();
$back = isset( wc_get_order_statuses()['wc-returned'] ) ? 'returned' : 'on-hold';

// 1. Upgrade: the two settings disagree, exactly like nabiad.com on 3.2.1.
$api( array( 'status_on_returned' => 'wc-' . $back, 'status_on_delivered' => '' ) );
update_option( 'rwsc_settings', array_merge( (array) $old_set, array( 'on_return' => 'failed', 'auto_complete' => 'yes' ) ), false );
RWSC_Settings::flush();
RWSC_Settings::migrate_return_status();
$t( 'old return setting removed', array_key_exists( 'on_return', get_option( 'rwsc_settings' ) ), false );
$t( 'Courier APIs value kept', RWSC_Api_Settings::get( 'status_on_returned' ), 'wc-' . $back );

// 2. Courier API reports a return.
$o = $make(); $ids[] = $o->get_id();
RWSC_Pathao_Orders::maybe_change_wc_status( $o, RWSC_Api_Settings::get( 'status_on_returned' ), 'API' );
RWSC_Shipments::update( $o, array( 'status' => 'returned' ), array( 'source' => 'api' ) );
$t( 'API return: one change only', $statuses[ $o->get_id() ], array( $back ) );

// 3. Staff marks the parcel Returned on the board.
$o = $make(); $ids[] = $o->get_id();
RWSC_Shipments::update( $o, array( 'status' => 'returned' ) );
$t( 'manual return: same status', $statuses[ $o->get_id() ], array( $back ) );

// 4. Bulk edit first, parcel second.
$o = $make(); $ids[] = $o->get_id();
$o->update_status( $back );
RWSC_Shipments::update( $o, array( 'status' => 'returned' ) );
$t( 'order already changed: untouched', $statuses[ $o->get_id() ], array( $back ) );

// 5. Delivered still completes the order.
$o = $make(); $ids[] = $o->get_id();
RWSC_Shipments::update( $o, array( 'status' => 'delivered' ) );
$t( 'delivered completes', $statuses[ $o->get_id() ], array( 'completed' ) );

// 6. No return status chosen.
$api( array( 'status_on_returned' => '' ) );
$o = $make(); $ids[] = $o->get_id();
RWSC_Shipments::update( $o, array( 'status' => 'returned' ) );
$t( 'nothing chosen: order left alone', wc_get_order( $o->get_id() )->get_status(), 'processing' );

// 7. Only the old setting was used: its value moves over.
update_option( 'rwsc_settings', array_merge( (array) get_option( 'rwsc_settings' ), array( 'on_return' => 'cancelled' ) ), false );
RWSC_Settings::flush();
RWSC_Settings::migrate_return_status();
$t( 'old value moved', RWSC_Api_Settings::get( 'status_on_returned' ), 'wc-cancelled' );

foreach ( $ids as $id ) {
	wc_get_order( $id )->delete( true );
}
null === $old_api ? delete_option( 'rwsc_api' ) : update_option( 'rwsc_api', $old_api, false );
null === $old_set ? delete_option( 'rwsc_settings' ) : update_option( 'rwsc_settings', $old_set, false );
echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
