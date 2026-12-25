<?php
// modfile.php <file.tmod>...: what Tmod reads out of real files
require __DIR__.'/../php/Tmod.php';
foreach (array_slice($argv, 1) as $file) {
    echo basename($file), ' ', json_encode(Terraria\Tmod::read((string) file_get_contents($file, false, null, 0, Terraria\Tmod::HEAD))), "\n";
}
