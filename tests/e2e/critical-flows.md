# Critical-flow coverage

The flows come from the [critical-flows wiki](https://github.com/woocommerce/woocommerce-accommodation-bookings/wiki/Critical-flows-WooCommerce-Accommodation-Booking). Each row names the Playwright test that covers the flow. A listed test is coverage, not proof that its CI job passed.

| Critical flow | Spec | Test |
| --- | --- | --- |
| Plugin activation | `product.spec.js` | Store admin can create an Accommodation product. The product type exists only while the plugin is active |
| Missing WooCommerce or Bookings | None | Not a browser test. `tests/phpunit/test-dependencies.php` covers inactive, missing and outdated Bookings. Nothing covers a missing WooCommerce |
| Setup and configuration | `product.spec.js` | Store admin can create an Accommodation product. The product page shows the check-out time that the settings screen saved |
| Create accommodation product | `product.spec.js` | Store admin can create an Accommodation product |
| Check-in and check-out labels | `partial-days.spec.js`, `single-product-block.spec.js` | A check-out-only day ends a stay and a check-in-only day starts one. Two rooms and an ordinary product on one page keep their own forms |
| Minimum and maximum nights | `product.spec.js` | Only the first eligible check-in or a later date can reach the cart |
| Calendar opens on click, calendar always visible | None | Not a browser test. `tests/integration/test-rates.php` covers saving the display mode from the product form. The calendar itself is Bookings code |
| Confirmation setting, booking that needs confirmation | `persistence.spec.js` | confirmation approval and deferred payment preserve the reserved room. `tests/integration/test-rates.php` covers saving the setting from the product form |
| Cancellation | `persistence.spec.js` | independent customers cannot oversell; cancellation permits a new booking. `tests/integration/test-rates.php` covers saving the setting from the product form |
| Room availability | `product.spec.js` | Verify the Number of Rooms Availability |
| Minimum advance booking | `product.spec.js` | Only the first eligible check-in or a later date can reach the cart |
| Maximum advance booking | None | Not covered |
| Standard and display rates | `product.spec.js` | Verify "Rates" Setting … "Range of certain night" |
| Night-range rates | `product.spec.js` | Verify "Rates" Setting … "Range of certain night" |
| Month-range rates | `product.spec.js` | Verify "Rates" Setting … "Range of months" |
| Order check-in and check-out dates and times | `order.spec.js` | Verify Booking Details Check-In and Check-Out Date and Time Display. |
| Confirmation email dates and times | `order.spec.js` | Verify Accommodation Booking Details in Confirmation Emails |
| Availability Calendar block | `calendar.spec.js` | Booked accommodation nights are unavailable in the Calendar block |

One test covers the night limits and the minimum advance booking: a product with a four-day minimum, a two-night minimum stay and a five-night maximum stay.

The suite also holds tests that the wiki does not list: partly booked days, two rooms in Single Product blocks, the [regression journeys](README.md#regression-journeys) and the PHP warnings check.
