<?php

echo "PHP Version: " . PHP_VERSION . "<br>";

echo "Loaded INI: " . php_ini_loaded_file() . "<br>";

echo "Extension Directory: " . ini_get('extension_dir') . "<br>";

echo "ZIP Extension: ";

var_dump(extension_loaded('zip'));

echo "<br>ZipArchive Class: ";

var_dump(class_exists('ZipArchive'));

?>