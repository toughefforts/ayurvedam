<?php
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    $num1 = rand(10,99);
    $num2 = rand(10,99);
    $operator = rand(0,1) ? '+' : '-';

    if ($operator === '-') {
        if ($num1 < $num2) {
            [$num1,$num2] = [$num2,$num1];
        }
        $answer = $num1 - $num2;
    } else {
        $answer = $num1 + $num2;
    }

    $_SESSION['captcha_question'] = "$num1 $operator $num2 = ?";
    $_SESSION['captcha_answer']   = $answer;
}