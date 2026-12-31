<?php

/*
 * 404 page helper (pages/404.php): serves a random potato image from
 * misc/potatoes and answers a hash check for the bundled potato.jpg.
 * Only JPEG and PNG files in that folder are eligible.
 */

class Potato{
    private static string $potato_dir = __DIR__;
    private static string $potatoes = '/misc/potatoes/';
    private static array $allowed_potatoes = ['image/jpeg', 'image/png'];
    /** Absolute path of the potatoes folder (two levels above this file). */
    public static function where_is_the_potatoes(){
        return dirname(self::$potato_dir,2).self::$potatoes;
    }
    private static function find_potatoes(): array{
        $potato_files = scandir(self::where_is_the_potatoes());
        if ($potato_files === false) {
            return [];
        }
        $filtered_potatoes = [];
        
        foreach ($potato_files as $potato_file) {
            $potato_path = self::where_is_the_potatoes().$potato_file;
            if ($potato_file === '.'|| $potato_file === '..') {
                continue;
            }
            $potato_type = mime_content_type($potato_path);
            if ($potato_type !== false && in_array($potato_type, self::$allowed_potatoes, true)) {
                $filtered_potatoes[] = $potato_file;
            }
        }
        return $filtered_potatoes;
    }

    /** Number of eligible potato images in the folder. */
    public static function how_many_potatoes(): int{
        return count(self::find_potatoes());
    }
    /** Random eligible potato image path, or null when the folder has none. */
    public static function give_me_random_potatoes(): ?string{
        $potatoes = self::find_potatoes();
        if ($potatoes === []) {
            return null;
        }
        return self::where_is_the_potatoes() . $potatoes[random_int(0, count($potatoes)-1)];
    }
}

/** True when the bundled potato.jpg hashes to the expected signature. */
function checkpotato(){
    $potato_signiture = "4511f3fffda93f6c21e1eeff7fefe51523baa9147371b5c26aaa0f0fd568d1cc";
    $potato_filehash = hash_file("sha256", "potato.jpg");
    return $potato_signiture == $potato_filehash;
}
?>