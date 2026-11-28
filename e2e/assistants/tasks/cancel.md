Write the tool `tools/cancel.php`.

- Its heading is "Cancel bookings".
- A text field "Guest email". While it is empty, the page shows the info message "Type a guest email." and no table.
- With an email in the field, a table shows the bookings of that guest that have the status "booked". Its columns are "Booking" (the id of the booking), "Room" and "Arrival", and every row has a tick box.
- Under the table is a button "Cancel ticked bookings". A click on it asks "Cancel N bookings?" first, with the number of ticked rows in place of N, and offers the two answers "Yes, cancel" and "Keep them".
- After "Yes, cancel" the tool cancels the ticked bookings with `$hotel->cancel()` and shows the success message "Cancelled N bookings." The table then shows only the bookings that are left.
- After "Keep them" nothing is cancelled.
