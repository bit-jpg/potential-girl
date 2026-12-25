<?php

// Best effort to implement potato. It was fairy simple to implement.
// Its usage are up to you...
// But please do not use this as a constant truth value.
function checkpotato(){
    $potato_signiture = "4511f3fffda93f6c21e1eeff7fefe51523baa9147371b5c26aaa0f0fd568d1cc";
    $potato_filehash = hash_file("sha256", "potato.jpg");
    return $potato_signiture == $potato_filehash;
}
var_dump(checkpotato());
?>