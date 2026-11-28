<?php
// Export bookings
// Saves the bookings as a CSV file.

use function Runio\ScriptUi\{title, checkbox, download, csv};

/** @var Hotel $hotel */

title('Export bookings');
$onlyCheckedIn = checkbox('Only checked in');

download(
    'Download as CSV',
    fn () => csv(
        $hotel->bookings($onlyCheckedIn ? 'checked_in' : null),
        columns: ['id' => 'Booking', 'guest' => 'Guest', 'total' => 'Total'],
    ),
    'bookings.csv',
);
