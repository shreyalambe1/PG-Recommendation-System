<?php
function searchByLocation($arr, $loc) {
    $result = [];
    foreach ($arr as $pg) {
        if ($pg['location'] == $loc) {
            $result[] = $pg;
        }
    }
    return $result;
}
?>