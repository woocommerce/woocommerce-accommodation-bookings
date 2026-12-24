<?php
/**
 * Preview a minimum stay on one property without saving it.
 *
 * @package WooCommerce\AccommodationBookings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Read-only minimum-stay review.
 *
 * @version x.x.x
 */
class WC_Accommodation_Minimum_Stay_Preview extends WC_Accommodation_Minimum_Stay {
	protected const ACTION = 'preview';
}
