Write the tool `tools/import.php`.

- Its heading is "Import guests".
- A file field "Guests as CSV" that takes CSV files only. The first line of such a file names its columns: name, email, country.
- When a file is uploaded, the page shows its rows in a table and, under the table, a button "Import N guests", with the number of rows in place of N.
- A click on the button adds the guests with `$hotel->importGuests()` and shows the success message "Imported N guests."
- After the import the uploaded file is gone from the field, and the table and the button are gone with it, so that the same file cannot be imported twice.
