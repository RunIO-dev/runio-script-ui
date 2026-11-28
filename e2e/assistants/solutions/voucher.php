<?php
// New voucher
// Makes a voucher for free nights.

use function Runio\ScriptUi\{title, text, number, button, field_error, valid, success};

/** @var Hotel $hotel */

title('New voucher');
$code = text('Code');
$nights = number('Nights', min: 1, max: 14, step: 1);

if (button('Create voucher', style: 'primary')) {
    if (preg_match('/^[A-Z0-9]{6,12}$/', $code) !== 1) {
        field_error('Code', 'Use 6 to 12 capital letters or digits.');
    } elseif ($hotel->hasVoucher($code)) {
        field_error('Code', 'This code is taken.');
    }
    if ($nights === null) {
        field_error('Nights', 'Enter 1 to 14 nights.');
    }

    if (valid()) {
        $hotel->addVoucher($code, (int) $nights);
        success('Voucher ' . $code . ' for ' . (int) $nights . ' nights created.');
    }
}
