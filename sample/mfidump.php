<?php

require_once dirname(__FILE__).'/../IO/MFi.php';

$mfidata = file_get_contents($argv[1]);
$mfi = new IO_MFI();
$mfi->parse($mfidata);
$mfi->dump();

