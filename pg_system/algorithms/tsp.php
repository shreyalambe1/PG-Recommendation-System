<?php
function tsp($graph, $n) {
    $visited = array_fill(0, $n, false);
    $visited[0] = true;

    $cost = 0;
    $current = 0;

    for ($i=0; $i<$n-1; $i++) {
        $min = PHP_INT_MAX;
        $next = -1;

        for ($j=0; $j<$n; $j++) {
            if (!$visited[$j] && $graph[$current][$j] < $min) {
                $min = $graph[$current][$j];
                $next = $j;
            }
        }

        $cost += $min;
        $visited[$next] = true;
        $current = $next;
    }

    return $cost;
}
?>