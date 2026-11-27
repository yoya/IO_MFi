<?php

require_once dirname(__FILE__).'/../IO/MFi.php';

if (($argc < 2) || (is_readable($argv[1]) === false)) {
    fprintf(STDERR, "Usage: php mfidump.php <mfi_file>\n");
    fprintf(STDERR, "ex) php mfidump.php test.mld\n");
    exit(1);
}

$mfidata = file_get_contents($argv[1]);
$mfi = new IO_MFI();
try {
    $mfi->parse($mfidata);
} catch (Exception $e) {
    fprintf(STDERR, "%s\n", $e->getMessage());
    exit(1);
}
$mfi->dump();
