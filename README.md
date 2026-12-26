MINI HOTEL ROOM BOOKING SYSTEM

HOW TO RUN
1. install xampp
2. cut or copy the unzipped folder and paste it in the folder named "htdocs" inside xampp folder
3. start xampp 
4. start apache and MySQL
5. open phpMyAdmin  through searching "http://localhost/phpMyAdmin" in your web browser
6. create a database named mini_hotel and import the SQL file "mini_hotel" into it
7. open it with a browser using the either path to any html file  
for example "http://localhost/concatenated-entities-mini_hotel-main/mini_hotel/index.html".
=================================================================================================================================
Use this admin account as admin accounts cannot be created through registration:
    admin / admin456
=================================================================================================================================
html files are all entirely html with the exception of index.html that has registration javascript code .
app : has all the java script code
login.php : log in related php code 
registration.php  : registration related php code
api.php : booking rooms related operations php code 
css : contains the style code for the html pages 
=================================================================================================================================
User guide : 
After opening the page , either create a user account using the registration system by clicking on create an account link button .
If u already have an account , enter the account information in the correct field and press log in .
a page with available rooms will show up , u can filter the options with the filter system integrated in the page .
u can filter the rooms using either  check-in and check-out dates, or room type, or room price by night, or all .
when u select a room , you will be moved the the booking page where it will automatically select the room that u selected in the previous stage.
enter the check-in and check-out date and book the room. rooms with an existing booking matching either 1 or both of the entry dates will result in a failure .
and finally u can manage the rooms u booked in the hotel , by either editing the check-in and or check-out dates , or even deleting the booking.
=================================================================================================================================
Admin guide:
an admin can do everything a normal user can do in addition to having a view over the entire system .
an admin can edit rooms , bookings , and even room types . all operations r clear and easy to understand within the admin page that is only accessed by an admin.
=================================================================================================================================
Optional : 

HOW TO RUN AUTOMATED TESTS (PHPUnit)

Prerequisites:
- Composer installed on your system (https://getcomposer.org/)
- In XAMPP's php.ini (C:\xampp\php\php.ini), ensure "extension=zip" is uncommented (remove the leading ";") and restart Apache if needed.

Steps:
1. Open phpMyAdmin ("http://localhost/phpMyAdmin"), create a new database named "mini_hotel_test", and import "mini_hotel_test.sql" into it.
   (Note: Tests truncate tables automatically, so never point tests to the main "mini_hotel" database.)
2. Open a terminal inside the "tests" folder (where composer.json is located).
3. Run "composer install" to download PHPUnit dependencies.
4. Run ".\vendor\bin\phpunit --bootstrap php\bootstrap.php php" (or add "--testdox" for readable output).
