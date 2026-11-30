<?php
    $important = "coconut.jpg";
    $hash_important = fopen("cocohash","r");

    if (hash_file('sha256',$important) == fread($hash_important,64)){
        fclose($hash_important);
        header('Refresh: 0; url=LoginPage.html');
        }
    else{
        die("Critical files not found.");
    };
?>
