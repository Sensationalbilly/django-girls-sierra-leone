<?php
// Mentor screening: a short technical test plus written answers, then an organiser reviews the application.

const MENTOR_QUIZ_QUESTIONS = 10;   // questions per attempt, picked at random from the bank
const MENTOR_QUIZ_PASS = 7;         // correct answers needed
const MENTOR_QUIZ_MINUTES = 15;     // time limit
const MENTOR_RETRY_DAYS_FAILED = 3; // wait after failing the test
const MENTOR_RETRY_DAYS_REJECTED = 7;

/** id => [topic, question, [options], index of the correct option] */
function mentor_question_bank(): array {
    return [
        'py1' => ['Python', 'What does len([3, 5, 7]) return?', ['3', '7', '15', 'An error'], 0],
        'py2' => ['Python', 'Which of these creates a dictionary?', ['{"name": "Awa"}', '["name", "Awa"]', '("name", "Awa")', '{"name", "Awa"}'], 0],
        'py3' => ['Python', 'What does this print?  for i in range(3): print(i)', ['0 1 2', '1 2 3', '0 1 2 3', '3'], 0],
        'py4' => ['Python', 'What is the result of "5" + "5" in Python?', ['"55"', '10', '"10"', 'A TypeError'], 0],
        'py5' => ['Python', 'Which keyword defines a function?', ['def', 'function', 'func', 'define'], 0],
        'dj1' => ['Django', 'You changed models.py. Which command creates the migration files?', ['python manage.py makemigrations', 'python manage.py migrate', 'python manage.py runserver', 'python manage.py createsuperuser'], 0],
        'dj2' => ['Django', 'Where do you register a model so it appears in the Django admin?', ['admin.py', 'urls.py', 'settings.py', 'views.py'], 0],
        'dj3' => ['Django', 'Which template syntax prints the value of a variable?', ['{{ post.title }}', '{% post.title %}', '{# post.title #}', '<%= post.title %>'], 0],
        'dj4' => ['Django', 'What must a Django view return?', ['An HttpResponse (for example from render())', 'A model', 'A URL pattern', 'The path to a template file as a string'], 0],
        'dj5' => ['Django', 'A learner sees "TemplateDoesNotExist". What is the most likely cause?', ['The template file is misnamed or in the wrong folder', 'The database has not been migrated', 'The server is not running', 'Python is not installed'], 0],
        'web1' => ['HTML & CSS', 'Which HTML tag creates a link to another page?', ['<a>', '<link>', '<href>', '<url>'], 0],
        'web2' => ['HTML & CSS', 'Which CSS property changes the colour of text?', ['color', 'font-color', 'text-color', 'foreground'], 0],
        'web3' => ['HTML & CSS', 'In a flex row, which property centres the items horizontally?', ['justify-content: center', 'align-items: center', 'text-align: center', 'float: center'], 0],
        'git1' => ['Git', 'Which command saves your staged changes into the project history?', ['git commit', 'git push', 'git add', 'git save'], 0],
        'git2' => ['Git', 'You edited some files. What do you run before committing them?', ['git add', 'git push', 'git pull', 'git clone'], 0],
        'sql1' => ['Databases', 'Which SQL statement reads data from a table?', ['SELECT', 'GET', 'READ', 'FETCH'], 0],
        'sql2' => ['Databases', 'Which clause keeps only the rows that match a condition?', ['WHERE', 'ORDER BY', 'GROUP BY', 'LIMIT'], 0],
        'net1' => ['Web basics', 'What does the HTTP status code 404 mean?', ['The page was not found', 'The server crashed', 'The request succeeded', 'The page moved permanently'], 0],
        'sec1' => ['Security', 'Why should a website store hashed passwords instead of the real ones?', ['So a stolen database does not reveal the real passwords', 'So people can sign in faster', 'To save storage space', 'So members can see their password if they forget it'], 0],
        'men1' => ['Mentoring', 'A beginner shows you an error message. What is the best first step?', ['Read the error together and find the line it points to', 'Rewrite their code for them', 'Tell them to restart the tutorial', 'Send them a different tutorial'], 0],
    ];
}

/**
 * Pick questions for a new attempt and shuffle each question's options.
 * Returns [['id' => 'py1', 'order' => [2, 0, 3, 1]], ...]; 'order' maps displayed position to original option.
 */
function mentor_quiz_new_attempt(): array {
    $ids = array_keys(mentor_question_bank());
    shuffle($ids);
    $picked = [];
    foreach (array_slice($ids, 0, MENTOR_QUIZ_QUESTIONS) as $id) {
        $order = [0, 1, 2, 3];
        shuffle($order);
        $picked[] = ['id' => $id, 'order' => $order];
    }
    return $picked;
}

/** Grade submitted answers (displayed positions). Returns [score, answers to store]. */
function mentor_quiz_grade(array $attempt, array $posted): array {
    $bank = mentor_question_bank(); $score = 0; $answers = [];
    foreach ($attempt as $i => $q) {
        $pos = isset($posted[$i]) && ctype_digit((string)$posted[$i]) ? (int)$posted[$i] : -1;
        $chosen = $pos >= 0 && $pos < 4 ? $q['order'][$pos] : null; // original option index
        $right = $chosen !== null && $chosen === $bank[$q['id']][3];
        if ($right) $score++;
        $answers[] = ['q' => $q['id'], 'a' => $chosen, 'ok' => $right];
    }
    return [$score, $answers];
}

/** The member's latest application, or null. */
function latest_mentor_application(int $uid): ?array {
    $stmt = db()->prepare('SELECT * FROM mentor_applications WHERE user_id = :u ORDER BY created_at DESC, id DESC LIMIT 1');
    $stmt->execute(['u' => $uid]);
    return $stmt->fetch() ?: null;
}

/**
 * Where a member stands: 'mentor', 'pending', 'wait' (until $until), or 'can_apply'.
 * @return array{0: string, 1: ?array, 2: ?int}
 */
function mentor_application_state(array $user): array {
    if ((int)$user['is_mentor'] === 1) return ['mentor', null, null];
    $app = latest_mentor_application((int)$user['id']);
    if (!$app) return ['can_apply', null, null];
    if ($app['status'] === 'pending') return ['pending', $app, null];
    if ($app['status'] === 'approved') return ['can_apply', $app, null]; // approved before, stopped mentoring: may turn it back on
    $days = $app['status'] === 'failed' ? MENTOR_RETRY_DAYS_FAILED : MENTOR_RETRY_DAYS_REJECTED;
    $until = strtotime($app['reviewed_at'] ?? $app['created_at']) + $days * 86400;
    return $until > time() ? ['wait', $app, $until] : ['can_apply', $app, null];
}
