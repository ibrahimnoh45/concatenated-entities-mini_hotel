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
