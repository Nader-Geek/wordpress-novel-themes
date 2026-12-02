<?php
/** Arabic translations for the comic build; preserve English technical fallbacks. */
$english = require __DIR__ . '/en_US.php';
$arabic = require __DIR__ . '/support/arabic-ui.php';
$out = array();
foreach ( $english as $source => $label ) {
    $out[ $source ] = $arabic[ $label ] ?? $label;
}
return $out;
