<?php
// Bookings
// All bookings, or those with one status.

use function Runio\ScriptUi\{title, select, table};

/** @var Hotel $hotel */

title('Bookings');
$status = select('Status', [
    'all' => 'All',
    'booked' => 'Booked',
    'checked_in' => 'Checked in',
    'cancelled' => 'Cancelled',
    'no_show' => 'No show',
]);

table(
    $hotel->bookings($status === 'all' ? null : $status),
    columns: ['id' => 'Booking', 'guest' => 'Guest', 'room' => 'Room', 'nights' => 'Nights', 'total' => 'Total'],
    empty: 'No bookings.',
);
