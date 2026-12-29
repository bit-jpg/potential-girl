<?php
include dirname(__DIR__) . "/resources/php_scripts/potato.php";
/*
 * Displays a random image og an potato on every reload.
 * Completely unnessesary
 * Inspired by Dogs of Amazon 
 */
$patatas = new Potato();
$patatas_image = $patatas->give_me_random_potatoes();
$patatas_image = str_ireplace(dirname(__DIR__,2),'', $patatas_image);
?>

<h1> 404... Page not found! </h1>
<p> You are trying to access a page that doesn't exist!</p>
<p> If you believe that this is an error, Contact your Admin. </p>
<p> While you are here, enjoy some handpicked potatoes!</p>
<img src="<?php echo $patatas_image?>">