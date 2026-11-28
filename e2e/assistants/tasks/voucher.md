Write the tool `tools/voucher.php`.

- Its heading is "New voucher".
- A text field "Code", a number field "Nights" that takes 1 to 14, and a button "Create voucher".
- A click on the button checks the fields. What is wrong is said under the field that it belongs to:
  - under "Code": "Use 6 to 12 capital letters or digits." when the code is not 6 to 12 characters long or has other characters than A to Z and 0 to 9;
  - under "Code": "This code is taken." when `$hotel->hasVoucher()` knows the code;
  - under "Nights": "Enter 1 to 14 nights." when the field is empty.
- When nothing is wrong, the tool adds the voucher with `$hotel->addVoucher()` and shows the success message "Voucher CODE for N nights created.", with the code and the number of nights in place of CODE and N.
- While something is wrong, no voucher is added.
