<?php
// Overview
// The numbers of the hotel at a glance.

use function Runio\ScriptUi\{title, columns, metric, chart};

/** @var Hotel $hotel */

title('Overview');

$bookings = $hotel->bookings();
$revenue = 0.0;
foreach ($bookings as $booking) {
    if ($booking['status'] !== 'cancelled') {
        $revenue += $booking['total'];
    }
}

columns(
    fn () => metric('Bookings', count($bookings)),
    fn () => metric('Guests in house', count($hotel->bookings('checked_in'))),
    fn () => metric('Revenue', number_format($revenue, 2)),
);

chart($hotel->bookingsPerDay(), x: 'day', y: 'bookings', title: 'Bookings per day');
