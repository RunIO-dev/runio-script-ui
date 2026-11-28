<?php
// Cleaning plan
// Asks the worker for the cleaning plan and shows how far it is.

use function Runio\ScriptUi\{title, refresh, progress, success, button, rerun};

/** @var Hotel $hotel */

title('Cleaning plan');
$plan = $hotel->cleaningPlan();

if ($plan !== null && $plan['done'] < $plan['total']) {
    refresh(2);    // the page asks again by itself until the plan is ready
    progress('Making the plan', $plan['done'], $plan['total'], text: $plan['done'] . ' of ' . $plan['total'] . ' rooms');

    return;
}

if ($plan !== null) {
    success('The plan is ready.');
}

if (button('Make the plan', style: 'primary')) {
    $hotel->startCleaningPlan();    // hands the work over and comes back at once
    rerun();
}
