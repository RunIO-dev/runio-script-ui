<?php

declare(strict_types=1);

// The only script in the web root. It serves every file of tools/ as an internal tool,
// and hands the hotel to each of them as $hotel.

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../src/Hotel.php';

$hotel = new Hotel(__DIR__ . '/../var/hotel.json', __DIR__ . '/../data/hotel.json');

Runio\ScriptUi\serve(
    __DIR__ . '/../tools',
    name: 'Hotel tools',
    variables: ['hotel' => $hotel],
);
