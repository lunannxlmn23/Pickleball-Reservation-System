<?php
require_once 'config.php';

echo "Database connection successful!";

$result = mysqli_query($conn, "SHOW TABLES");

echo "<h3>Available Tables:</h3>";

while ($row = mysqli_fetch_array($result)) {
    echo $row[0] . "<br>";
}
?>