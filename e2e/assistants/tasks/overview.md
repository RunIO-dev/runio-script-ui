Write the tool `tools/overview.php`.

- Its heading is "Overview".
- Three metrics side by side, in this order:
  - "Bookings": the number of all bookings;
  - "Guests in house": the number of bookings with the status "checked_in";
  - "Revenue": the sum of the totals of all bookings that are not cancelled, written with two decimals and a comma for the thousands, such as 1,234.50.
- Under them a bar chart with the title "Bookings per day". It shows the rows of `$hotel->bookingsPerDay()`: one bar for each day, as high as the number of bookings of that day.
