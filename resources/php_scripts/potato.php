<?php
/* Its kinda scary
 * The more I looked at my code...
 * The more I realise:
 * This is just python with more wacky ass syntax
 * ==============================================
 * 12/26/26 jayden
 */

class Potato{
    private static string $potato_dir = __DIR__ . '/misc/potatoes/';
    private static array $allowed_potatoes = ['image/jpeg', 'image/png'];
    public static function where_is_the_potatoes(){
        return self::$potato_dir;
    }
    public static function how_many_potatoes(){
        $potato_files = scandir(self::where_is_the_potatoes());
        $filtered_potatoes = [];

        foreach ($potato_files as $potato){
            if ($potato == '.' or $potato == '..'){
                continue;
            }
            $curr_path = self::$potato_dir . $potato;
            $curr_file_type = mime_content_type($curr_path);

            if (in_array($curr_file_type, self::$allowed_potatoes)){
                $filtered_potatoes[] = $potato;
            }
            }
        return count($filtered_potatoes);
    }
    public static function return_random_potato(){
        $potato_files = scandir(self::where_is_the_potatoes());
        $filtered_potatoes = [];

        foreach ($potato_files as $potato){
            if ($potato == '.' or $potato == '..'){
                continue;
            }
            $curr_path = self::$potato_dir . $potato;
            $curr_file_type = mime_content_type($curr_path);

            if (in_array($curr_file_type, self::$allowed_potatoes)){
                $filtered_potatoes[] = $potato;
            }
            }
        $roll_for_potato = rand(0, count($filtered_potatoes) -1);
        $final_potato = self::$potato_dir.$filtered_potatoes[$roll_for_potato];
        return $final_potato;

    }
}
function checkpotato(){
    $potato_signiture = "4511f3fffda93f6c21e1eeff7fefe51523baa9147371b5c26aaa0f0fd568d1cc";
    $potato_filehash = hash_file("sha256", "potato.jpg");
    return $potato_signiture == $potato_filehash;
}
?>