<?php
/**
 * Registration of the plugin's abilities.
 *
 * @package WooCommerceAccommodationBookings\Tests
 */

/**
 * Every ability must reach the Abilities API through WooCommerce's loader.
 *
 * @version x.x.x
 */
class Accommodation_Abilities_Test extends WP_UnitTestCase {
	/** Tracking covers only abilities from the loader, which skips a class it cannot use without an error. */
	public function test_woocommerce_loader_registers_every_ability() {
		$expected = array(
			'woocommerce-accommodation-bookings/apply-minimum-stay',
			'woocommerce-accommodation-bookings/check-stay-readiness',
			'woocommerce-accommodation-bookings/explain-stay-quote',
			'woocommerce-accommodation-bookings/get-stay-rules',
			'woocommerce-accommodation-bookings/preview-minimum-stay',
			'woocommerce-accommodation-bookings/preview-portfolio-minimum-stay',
		);

		$registered = array_values( preg_grep( '#^woocommerce-accommodation-bookings/#', array_keys( wp_get_abilities() ) ) );
		sort( $registered );
		$this->assertSame( $expected, $registered );

		$defined = array();
		// phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment -- WooCommerce core hook.
		foreach ( apply_filters( 'woocommerce_ability_definition_classes', array() ) as $class ) {
			if ( is_subclass_of( $class, \Automattic\WooCommerce\Abilities\AbilityDefinition::class ) && 0 === strpos( $class::get_name(), 'woocommerce-accommodation-bookings/' ) ) {
				$defined[] = $class::get_name();
			}
		}
		sort( $defined );
		$this->assertSame( $expected, $defined );
	}
}
