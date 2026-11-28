Write the tool `tools/notice.php`.

- Its heading is "Post a notice".
- A choice "Urgency" between "Normal" and "Urgent", as radio buttons that are both in view. "Normal" is chosen at the start.
- Tick boxes "Floors" for "Ground floor", "First floor" and "Second floor". None is ticked at the start.
- A text area "Message".
- A button "Post notice". A click on it checks the fields. What is wrong is said under the field that it belongs to: "Tick at least one floor." under "Floors" when no floor is ticked, and "Write a message." under "Message" when the message is empty.
- When nothing is wrong, the tool posts the notice with `$hotel->addNotice()` and shows the success message "Notice posted for N floors.", with the number of ticked floors in place of N.
- Under the button a heading "Notices" and a table of `$hotel->notices()` with the columns "Posted", "Urgency", "Floors" and "Message". A notice that was just posted stands in the table at once.
