<?php

require_once dirname(__FILE__).'/../IO/MFi.php';

function usage() {
    fprintf(STDERR, "Usage: php mfidump.php <mfi_file>\n");
    fprintf(STDERR, "       php mfidump.php -f <mfi_file> [-h]\n");
    fprintf(STDERR, "ex) php mfidump.php test.mld\n");
    fprintf(STDERR, "ex) php mfidump.php -f test.mld -h\n");
}

$options = getopt("f:h");

// -f <file>, or the old positional form: mfidump.php <file>
$filename = null;
if (isset($options['f'])) {
    $filename = $options['f'];
} else {
    for ($i = 1; $i < $argc; $i++) {
        if ($argv[$i] !== '-h') {
            $filename = $argv[$i];
            break;
        }
    }
}
if (is_array($filename) || is_null($filename)) {
    usage();
    exit(1);
}
if ($filename === '-') {
    $filename = 'php://stdin';
} else if (is_readable($filename) === false) {
    usage();
    exit(1);
}

$mfidata = file_get_contents($filename);
$mfi = new IO_MFI();
try {
    $mfi->parse($mfidata);
} catch (Exception $e) {
    fprintf(STDERR, "%s\n", $e->getMessage());
    exit(1);
}
$mfi->dump(array('hexdump' => isset($options['h'])));
