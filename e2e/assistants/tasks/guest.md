Write the tool `tools/guest.php`.

- Its heading is "Guest".
- A select field "Guest" with the names of all guests. The first guest is chosen at the start.
- A tick box "Show cancelled".
- Two tabs, "Bookings" and "Notes":
  - "Bookings" has a table of the bookings of the chosen guest, with the columns "Booking" (the id of the booking), "Room", "Arrival" and "Status". While "Show cancelled" is not ticked, the cancelled bookings are left out.
  - "Notes" shows the notes about the chosen guest as text, or "No notes." when there are none.
- Under the tabs a part "Contact" that opens and closes with a click. It is closed at the start, and it holds the email and the phone number of the chosen guest.
