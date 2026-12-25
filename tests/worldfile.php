<?php
// worldfile.php <file.wld>...: what WorldFile reads out of real files
require __DIR__.'/../php/WorldFile.php';
foreach (array_slice($argv, 1) as $file) {
    echo basename($file), ' ', json_encode(Terraria\WorldFile::read((string) file_get_contents($file, false, null, 0, Terraria\WorldFile::HEAD), filesize($file))), "\n";
}
