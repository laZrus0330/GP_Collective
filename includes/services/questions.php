<?php
/**
 * includes/services/questions.php
 * ─────────────────────────────────────────────────────────────────────────────
 * IT 107 Handbook question bank (§5). Users choose and answer three
 * different questions at registration (handbook: "the user picks 3
 * different questions from the bank").
 */
declare(strict_types=1);

function get_question_bank(): array
{
    return [
        1 => 'What was the name of your first pet?',
        2 => 'Who was your best friend in elementary school?',
        3 => 'Who was your favorite teacher in high school?',
        4 => "What is your mother's maiden first name?",
        5 => 'What street did you live on in Grade 1?',
        6 => 'What was the first song you learned by heart?',
        7 => 'What was the name of your elementary school?',
        8 => 'What dish did you cook for the first time?',
    ];
}

function validate_question_index(mixed $index): bool
{
    if (is_string($index) && ctype_digit($index)) {
        $index = (int) $index;
    }
    return is_int($index) && $index >= 1 && $index <= 8;
}
