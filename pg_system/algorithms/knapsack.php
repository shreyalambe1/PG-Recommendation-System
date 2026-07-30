<?php
function knapsack($budget, $price, $value, $n) {
    $dp = array_fill(0, $n+1, array_fill(0, $budget+1, 0));

    for ($i=0; $i<=$n; $i++) {
        for ($w=0; $w<=$budget; $w++) {

            if ($i==0 || $w==0)
                $dp[$i][$w]=0;

            elseif ($price[$i-1] <= $w)
                $dp[$i][$w] = max(
                    $value[$i-1] + $dp[$i-1][$w-$price[$i-1]],
                    $dp[$i-1][$w]
                );
            else
                $dp[$i][$w] = $dp[$i-1][$w];
        }
    }
    return $dp[$n][$budget];
}
?>