<?php
// Chapters of the official Django Girls tutorial, grouped for the progress tracker.
// Slugs match the tutorial URLs: https://tutorial.djangogirls.org/en/{slug}/
const TUTORIAL_BASE = 'https://tutorial.djangogirls.org/en/';

const CURRICULUM = [
    'Getting started' => [
        'how_the_internet_works' => 'How the Internet works',
        'intro_to_command_line'  => 'Introduction to the command line',
        'python_installation'    => 'Python installation',
        'code_editor'            => 'Code editor',
        'python_introduction'    => 'Introduction to Python',
    ],
    'Django basics' => [
        'django'                 => 'What is Django?',
        'django_installation'    => 'Django installation',
        'django_start_project'   => 'Your first Django project',
        'django_models'          => 'Django models',
        'django_admin'           => 'Django admin',
        'deploy'                 => 'Deploy',
    ],
    'Building the blog' => [
        'django_urls'             => 'Django URLs',
        'django_views'            => 'Django views',
        'html'                    => 'Introduction to HTML',
        'django_orm'              => 'Django ORM and QuerySets',
        'django_templates'        => 'Django templates',
        'css'                     => 'CSS: make it pretty',
        'template_extending'      => 'Template extending',
        'extend_your_application' => 'Extend your application',
        'django_forms'            => 'Django forms',
    ],
];

// One-line summary of what each chapter teaches, shown on the homepage timeline.
const CHAPTER_SUMMARIES = [
    'how_the_internet_works'  => 'How browsers, servers and domain names work together to show a web page.',
    'intro_to_command_line'   => 'Move between folders and run commands in the terminal.',
    'python_installation'     => 'Install Python 3 on Windows, macOS or Linux.',
    'code_editor'             => 'Choose and set up the editor you will write your code in.',
    'python_introduction'     => 'Variables, lists, conditions, loops and functions.',
    'django'                  => 'What a web framework does and why Django is a good choice.',
    'django_installation'     => 'Create a virtual environment and install Django.',
    'django_start_project'    => 'Start your blog project and run the development server.',
    'django_models'           => 'Describe a blog post as a model and create its database table.',
    'django_admin'            => 'Add, edit and delete posts in the built-in admin panel.',
    'deploy'                  => 'Push your code to GitHub and publish it on PythonAnywhere.',
    'django_urls'             => 'Connect web addresses to the pages of your site.',
    'django_views'            => 'Write the logic that decides what each page shows.',
    'html'                    => 'Build your first template with HTML.',
    'django_orm'              => 'Read, filter and sort posts from the database.',
    'django_templates'        => 'Show real data from your database inside HTML.',
    'css'                     => 'Style the blog with Bootstrap and your own CSS.',
    'template_extending'      => 'Reuse one base layout across every page.',
    'extend_your_application' => 'Add a detail page for each blog post.',
    'django_forms'            => 'Let people create and edit posts from the site itself.',
];

/** @return array<string,array{title:string,section:string,number:int}> */
function chapters(): array {
    static $flat = null;
    if ($flat === null) {
        $flat = []; $n = 0;
        foreach (CURRICULUM as $section => $items) {
            foreach ($items as $slug => $title) $flat[$slug] = ['title' => $title, 'section' => $section, 'number' => ++$n];
        }
    }
    return $flat;
}
function chapter_url(string $slug): string { return TUTORIAL_BASE . $slug . '/'; }
