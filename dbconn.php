<?php
$servername = "localhost"; //change me
$username = "username"; //change me
$password = "password"; //change me
$dbname = "mydb"; //change me

// Create connection
$conn = mysqli_connect($servername, $username, $password, $dbname);

// Check connection
if (!$conn) {
  die("Connection failed: " . mysqli_connect_error());
}
echo "Connected to Database Sucessful!";
?>