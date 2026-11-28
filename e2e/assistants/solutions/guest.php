<?php
// Guest
// What the hotel knows about one guest.

use function Runio\ScriptUi\{title, select, checkbox, tabs, table, note, expander};

/** @var Hotel $hotel */

title('Guest');
$email = select('Guest', array_column($hotel->guests(), 'name', 'email'));
$showCancelled = checkbox('Show cancelled');

$guest = $hotel->guest($email);
$bookings = array_values(array_filter(
    $hotel->bookingsOf($email),
    fn (array $booking): bool => $showCancelled || $booking['status'] !== 'cancelled',
));

tabs([
    'Bookings' => fn () => table(
        $bookings,
        columns: ['id' => 'Booking', 'room' => 'Room', 'arrival' => 'Arrival', 'status' => 'Status'],
        empty: 'No bookings.',
    ),
    'Notes' => fn () => note($guest['notes'] !== '' ? $guest['notes'] : 'No notes.'),
]);

expander('Contact', function () use ($guest): void {
    note($guest['email']);
    note($guest['phone']);
});
