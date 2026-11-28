Write the tool `tools/cleaning.php`.

A worker makes the cleaning plan in the background. `$hotel->startCleaningPlan()` asks the worker for a plan and comes back at once. `$hotel->cleaningPlan()` says how far the worker is.

- Its heading is "Cleaning plan".
- While no plan is being made, the page has a button "Make the plan". A click on it asks the worker for a plan.
- While a plan is being made, the page has no button. In its place it shows a progress bar "Making the plan" with the text "X of Y rooms" beside it: the number of rooms that are planned in place of X, and the number of all rooms in place of Y.
- While a plan is being made, the page keeps itself up to date: every 2 seconds it asks again, without the user doing anything.
- When the plan is ready, the progress bar is gone, the page shows the success message "The plan is ready." and the button is back.
