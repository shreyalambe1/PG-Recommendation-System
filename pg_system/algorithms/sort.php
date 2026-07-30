<?php
function sortByPrice(&$arr) {
    usort($arr, function($a, $b) {
        return $a['price'] - $b['price'];
    });
}
?>