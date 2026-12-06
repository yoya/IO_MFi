<?php

require_once dirname(__FILE__).'/../IO/MFi.php';

$options = getopt("f:");

function usage() {
    fprintf(STDERR, "Usage: php mfirebuild.php -f <mfi_file>\n");
    fprintf(STDERR, "ex) php mfirebuild.php -f test.mld > out.mld\n");
}

if (isset($options['f']) === false || is_array($options['f'])) {
    usage();
    exit(1);
}
$filename = $options['f'];
if ($filename === "-") {
    $filename = "php://stdin";
} else if (is_readable($filename) === false) {
    usage();
    exit(1);
}

$mfidata = file_get_contents($filename);
$mfi = new IO_MFi();
try {
    $mfi->parse($mfidata);
    $out = $mfi->build();
} catch (Exception $e) {
    fprintf(STDERR, "%s\n", $e->getMessage());
    exit(1);
}
echo $out;
